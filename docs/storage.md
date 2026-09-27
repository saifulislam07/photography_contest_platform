# Storage (Cloudflare R2) and photo uploads

Photos never pass through PHP. The browser uploads them **directly to the bucket** with
S3 multipart uploads and short-lived presigned part URLs (Uppy + `@uppy/aws-s3` 5.x in
`resources/js/Components/PhotoUploader.vue`). Our API (`App\Http\Controllers\UploadController`)
only starts, signs, completes (and verifies) and aborts uploads.

```
browser ──POST /uploads──────────────▶ app: check category rules, CreateMultipartUpload
browser ──POST /uploads/{id}/parts───▶ app: presign UploadPart (15 min)
browser ──PUT part (bytes)───────────▶ bucket            ◀── needs CORS
browser ──POST /uploads/{id}/complete▶ app: CompleteMultipartUpload, HEAD size check,
                                           queue ProcessUpload (media queue)
```

Object keys: `originals/{edition_year}/{user_id}/{upload_uuid}.{ext}` — never the user's file name.

## Buckets

| Disk (`config/filesystems.php`) | Bucket env | Contents | Public? |
|---|---|---|---|
| `s3_private` | `R2_PRIVATE_BUCKET` | originals, judge previews | **No** — signed URLs only |
| `s3_public` | `R2_PUBLIC_BUCKET` | watermarked public derivatives | Yes, via `R2_PUBLIC_URL` (custom domain) |
| backups (Phase 20) | `R2_BACKUP_BUCKET` | database backups | No |

Create an R2 API token with **Object Read & Write** on these buckets and put it in
`R2_ACCESS_KEY_ID` / `R2_SECRET_ACCESS_KEY`. `R2_ENDPOINT` is
`https://<account-id>.r2.cloudflarestorage.com`.

## 1. CORS on the private bucket (required)

Browsers PUT the parts straight to R2, so the bucket must allow our origin and must
**expose `ETag`** (Uppy needs every part's ETag to complete the upload).

R2 dashboard → bucket → *Settings* → *CORS policy* → paste (replace the origins):

```json
[
  {
    "AllowedOrigins": ["https://photoawards.example.com", "https://staging.photoawards.example.com"],
    "AllowedMethods": ["PUT", "GET", "HEAD"],
    "AllowedHeaders": ["content-type", "content-md5", "x-amz-*"],
    "ExposeHeaders": ["ETag"],
    "MaxAgeSeconds": 3600
  }
]
```

For local development add `http://localhost:8000` (or your Laragon host) to a **dev** bucket
only — never to production.

## 2. Lifecycle rule (required)

Browsers that close mid-upload leave incomplete multipart uploads behind; they cost storage
until aborted. `php artisan uploads:cleanup` (hourly) aborts the ones it knows about after 24 h;
the lifecycle rule is the safety net for everything else.

R2 dashboard → bucket → *Settings* → *Object lifecycle rules* → *Add rule*:

- Name: `abort-incomplete-multipart`
- Applies to: whole bucket
- Action: **Abort incomplete multipart uploads** after **1 day**

Equivalent S3 API configuration (for `aws s3api put-bucket-lifecycle-configuration` or IaC):

```json
{
  "Rules": [
    {
      "ID": "abort-incomplete-multipart",
      "Status": "Enabled",
      "Filter": { "Prefix": "" },
      "AbortIncompleteMultipartUpload": { "DaysAfterInitiation": 1 }
    }
  ]
}
```

## 3. Retention (app side)

`config/uploads.php` / `.env`:

| Setting | Default | Effect |
|---|---|---|
| `UPLOADS_PENDING_TTL_HOURS` | 24 | unfinished uploads are aborted and forgotten |
| `UPLOADS_UNATTACHED_TTL_DAYS` | 30 | processed uploads never used in an entry are deleted |
| `UPLOADS_REJECTED_TTL_DAYS` | 7 | rejected/failed uploads are deleted |
| `UPLOADS_MAX_PENDING_PER_USER` | 20 | unfinished uploads a user may have at once |

## Local development

The API talks plain S3, so any S3-compatible server works. Options:

**A. An R2 dev bucket (closest to production).** Create `contest-dev-private`, give it the CORS
policy above with `http://localhost:8000`, and set `R2_*` in `.env`.

**B. SeaweedFS on your machine (offline).** *MinIO's community server is archived and no longer
distributed — do not use it.* SeaweedFS ships a single binary with an S3 API that supports
multipart uploads and presigned URLs:

```bash
# https://github.com/seaweedfs/seaweedfs/releases — download windows_amd64.zip / linux / darwin
cat > s3.json <<'JSON'
{"identities":[{"name":"dev","credentials":[{"accessKey":"devkey","secretKey":"devsecret123"}],
  "actions":["Admin","Read","Write","List","Tagging"]}]}
JSON
weed server -dir=./seaweed-data -ip=127.0.0.1 -s3 -s3.port=8333 -s3.config=s3.json
```

```dotenv
R2_ENDPOINT=http://127.0.0.1:8333
R2_ACCESS_KEY_ID=devkey
R2_SECRET_ACCESS_KEY=devsecret123
R2_REGION=us-east-1
R2_USE_PATH_STYLE_ENDPOINT=true
R2_PRIVATE_BUCKET=contest-private
R2_PUBLIC_BUCKET=contest-public
```

Then create the bucket and apply the CORS JSON from section 1 (with your local origin):

```bash
php artisan tinker --execute='
$s3 = Storage::disk("s3_private")->getClient(); $b = config("filesystems.disks.s3_private.bucket");
$s3->createBucket(["Bucket" => $b]);
$s3->putBucketCors(["Bucket" => $b, "CORSConfiguration" => ["CORSRules" => [[
  "AllowedOrigins" => ["http://localhost:8000"], "AllowedMethods" => ["PUT","GET","HEAD"],
  "AllowedHeaders" => ["content-type","content-md5","x-amz-*"], "ExposeHeaders" => ["ETag"], "MaxAgeSeconds" => 3600]]]]);'
```

With `APP_ENV=local`, `/account/uploads/test` is a test bench for the uploader (an active
edition in an entry phase and one active category are needed).

## Processing pipeline (Phase 8B)

`App\Jobs\ProcessUpload` runs on the **`media`** queue (3 tries, back-off 30 s / 2 min / 10 min,
10-minute timeout, 1.5 GB memory for decoding) once an upload is complete:

1. Streams the original to a temp file.
2. Real MIME type (`finfo`) and true dimensions (`getimagesize`, header only) — the file name and
   declared type are never trusted. Rejects, with a reason shown to the photographer: not an image,
   a type the category does not accept (e.g. a PNG renamed `.jpg`), more than
   `UPLOADS_MAX_PIXELS` (decompression bombs), long edge outside the category limits, or undecodable.
3. SHA-256 of the original.
4. EXIF/XMP summary into `uploads.meta`: camera, lens, focal length, aperture, shutter, ISO, date
   taken, software, `gps_present` (**never coordinates**), embedded colour profile.
5. Derivatives, re-encoded JPEG with **all metadata stripped** and keys from the UUID only:

   | Kind | Long edge | Disk | Who sees it |
   |---|---|---|---|
   | `thumbs/{uuid}.jpg` | 400 px | private | owner, staff (signed URL, 10 min) |
   | `previews/{uuid}.jpg` | 2400 px | private | judges (Phase 16), staff |
   | `public/{uuid}.jpg` | 1600 px, watermarked | public | website |

6. Monochrome categories: share of clearly coloured pixels → `monochrome_suspect` flag (never a rejection).
7. 64-bit dHash in `image_hashes`; `upload_duplicates` records exact (same SHA-256) and near
   (Hamming distance ≤ `UPLOADS_DUPLICATE_MAX_DISTANCE`) matches in the same edition. Flags only.
8. Status `ready`, `UploadProcessed` event. `<PhotoUploader>` polls and shows the thumbnail or the reason.

Watermark: *Admin → Settings → Watermark* (transparent PNG, position, opacity, width).

### Colour profiles (sRGB) — needs Imagick in production

GD (the driver available without Imagick) cannot convert colour profiles: it ignores the embedded
ICC profile, so an Adobe RGB or Display P3 original produces slightly desaturated derivatives.
The pipeline detects the profile and sets `meta.needs_srgb_conversion = true` for such uploads.
For true sRGB conversion (and TIFF support) install the **Imagick** PHP extension on the queue
servers — `App\Providers\AppServiceProvider` then picks the Imagick driver automatically; the
profile conversion itself is wired up with the deployment work in Phase 20.

## Manual acceptance test (Phase 8A)

1. Chrome DevTools → *Network* → throttle to "Fast 4G".
2. Upload a ~50 MB JPEG on `/account/uploads/test`; reload the page at ~40 %.
3. The file reappears and continues from the parts already stored (Golden Retriever +
   `ListParts`) instead of starting over; it finishes as *Uploaded — processing*.
