# Winners gallery, archive and press (Phase 21)

A permanent showcase of every edition's results, and an area for journalists.

## Pages

| URL | Shows |
|---|---|
| `/winners` | the latest published edition (or a "coming soon" page with a notify-me form) |
| `/winners/{year}` | the edition: the top award full-bleed, overall awards with citations, then each category's winners and finalists |
| `/winners/{year}/{category}` | every winner and finalist of a category, with links to the other categories |
| `/winners/{year}/entry/{code}` | one entry: the image (or a series as a numbered sequence with the statement), awards and citations, the photographer, previous/next in the category, share links |
| `/archive` | every published edition with its cover, and winners, finalists, categories and jury counts |
| `/og/winners/{year}/{code}.jpg` | the 1200 × 630 share image of an entry |
| `/press` | press releases, award-winning images, the press kit, and the access request form |

The home page shows the latest winners: during the entry phases (when a published edition
exists) and in the results/archived phases (`config/home.php`). The menu gets a *Winners* link
once anything is published; the footer links the archive and the press page.

## What appears — the embargo

`App\Services\Gallery\WinnersGallery` is the only source of gallery data. It knows nothing about
an edition until `results_published_at` is set (Phase 18); unpublished years answer 404
everywhere, including the share images, the press downloads and the sitemap. It lists
**submitted** entries that won an award, or — with *Settings → Gallery & press → Show finalists* —
reached the final. Disqualified and withdrawn entries drop out.

Order: overall prizes first, winners before honorable mentions, by prize rank, then finalists by
their final rank.

The data is cached (`GalleryCache`, 10 minutes). Publishing, award and result changes,
moderation, edits of titles and captions, and changes to a photographer's name, country, bio or
public-display setting clear it at once.

## Photographers

Each photographer decides in *Profile → Public display* (default on, worded on the page) whether
their display name, country and short bio appear. Off: their work is shown as "Name not shown",
the share image has no name, and press credits read "Courtesy of …". Deleted accounts are never
named. See `docs/privacy-data-map.md`.

## Images

After publishing, `BuildShowcase` (media queue) makes, from the 2400 px judging preview:

- `showcase/{uuid}/{640,960,1280,2048}.webp` on the public disk for the grids and the lightbox
  (`srcset`, never upscaled). Award winners are **without the watermark** when *Settings →
  Gallery & press* says so; finalists always keep it.
- `press/{uuid}.jpg` (private) for award winners: up to 4000 px from the original (the preview if
  the original was purged), metadata stripped.

Until they exist, pages use the 1600 px watermarked public derivative. Changing the gallery
settings rebuilds what is affected. By hand: `php artisan gallery:build [year] [--force] [--queue]`.

Share images are rendered on first request and stored on the public disk under
`og/winners/{year}/`; the file name includes a hash of the text, so a hidden name or a new title
produces a new image.

The grid is CSS-only (rows justified by aspect ratio, no layout script, no layout shift). The
lightbox works with ← → and Esc, swipes on touch screens, keeps focus inside and returns it.
The largest image of each page is preloaded from the HTML (`preloadImage` view data).

## Performance

Lighthouse 12, mobile profile (simulated slow 4G, 4× CPU), demo data, measured on 2026-10-06
on a developer machine behind an HTTP/2 + gzip proxy (as Nginx/Cloudflare serve production),
two to three runs each:

| Page | Score | FCP | LCP | TBT | CLS |
|---|---|---|---|---|---|
| `/winners/2026` | 90–99 | 1.2–1.6 s | 1.8–3.5 s | 90 ms | 0.002 |
| `/winners/2026/street` | 92–97 | 1.2–1.6 s | 2.5–3.2 s | 70–90 ms | 0.016 |
| `/winners/2026/entry/…` | 98–99 | 1.2–1.6 s | 1.9–2.3 s | 80–100 ms | 0.003 |
| `/archive` | 97–98 | 1.2–1.6 s | 2.3 s | 70 ms | 0.003 |

Served straight from `php -S` (HTTP/1.1, no compression) the same pages score 70–89: compression
and HTTP/2 are part of the result. What keeps it fast: responsive WebP sizes (960 px is what phones
pick), the largest image preloaded from the HTML and eager, everything else lazy, CSS-only grid
(no layout shift), and the edition page rendering its first two categories with the page and the
rest right after. Re-measure on staging behind Cloudflare before a season.

## Press

- **Releases** are news posts tagged `press` (Admin → News → Tags).
- **Press kit**: Admin → Press → *Press kit*: files (JPEG, PNG, WebP, PDF, ZIP, up to 15 MB) with a
  credit line and licence note. Stored privately; images get a small public preview.
- **Award images** of the latest published edition are listed automatically with their credit.

Everyone sees the lists. Downloading needs access:

1. The journalist sends name, outlet, work email, optional website and message, and accepts the
   credit terms (Turnstile, rate-limited). They get `press.request_received`; the press address
   (Settings → General → press email, else support) gets `press.request_staff`.
2. Staff with `press.manage` approve or decline in Admin → Press. Approval sets access for
   *Settings → Gallery & press → access days* (default 30) and emails `press.access_granted`
   with a personal signed link valid until then. Declining emails the reason.
3. The link signs the journalist in to the press area in that browser. Every download button is
   its own signed link that expires after *link minutes* (default 60) and works only while the
   request is approved and not expired. Staff can revoke access at any time.
4. Downloads count on the request and are written to the activity log (`press`).

Permissions: `press.view`, `press.manage` (contest managers; support for handling requests).
