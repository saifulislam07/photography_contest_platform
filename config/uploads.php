<?php

/*
| Direct-to-storage photo uploads (Phase 8A). Files go from the browser straight
| to S3/R2 with presigned multipart URLs; PHP never handles the bytes.
*/

return [

    // Disk holding originals (must be an S3-compatible disk). See docs/storage.md.
    'disk' => env('UPLOADS_DISK', 's3_private'),

    // How long a presigned part URL stays valid.
    'part_url_ttl_minutes' => (int) env('UPLOADS_PART_URL_TTL_MINUTES', 15),

    // Abort and forget uploads that never completed.
    'pending_ttl_hours' => (int) env('UPLOADS_PENDING_TTL_HOURS', 24),

    // Delete processed uploads never attached to an entry.
    'unattached_ttl_days' => (int) env('UPLOADS_UNATTACHED_TTL_DAYS', 30),

    // Delete rejected/failed uploads (and their originals).
    'rejected_ttl_days' => (int) env('UPLOADS_REJECTED_TTL_DAYS', 7),

    // Abuse guard: unfinished uploads a user may have at once.
    'max_pending_per_user' => (int) env('UPLOADS_MAX_PENDING_PER_USER', 20),

    // Disk for the watermarked public derivative (served through the CDN domain).
    'public_disk' => env('UPLOADS_PUBLIC_DISK', 's3_public'),

    // Lifetime of signed URLs for private derivatives (thumb, judge preview).
    'signed_url_ttl_minutes' => (int) env('UPLOADS_SIGNED_URL_TTL_MINUTES', 10),

    // Processing (Phase 8B)
    'processing' => [
        // Refuse "decompression bombs" before decoding: width × height limit.
        'max_pixels' => (int) env('UPLOADS_MAX_PIXELS', 200_000_000),
        // PHP memory for decoding very large originals in the job.
        'memory_limit' => env('UPLOADS_JOB_MEMORY', '1536M'),
        // Derivatives: long edge in px, JPEG quality.
        'derivatives' => [
            'thumb' => ['long_edge' => 400, 'quality' => 80],
            'preview' => ['long_edge' => 2400, 'quality' => 90],
            'public' => ['long_edge' => 1600, 'quality' => 85],
        ],
        // Monochrome check: a pixel counts as coloured when max(|r-g|,|g-b|,|r-b|) exceeds
        // `chroma_tolerance`; the image is flagged when more than `max_colour_ratio` of pixels are.
        'monochrome' => [
            'chroma_tolerance' => 18,
            'max_colour_ratio' => 0.02,
        ],
        // Near-duplicate threshold: maximum Hamming distance between 64-bit dHashes.
        'duplicate_max_distance' => (int) env('UPLOADS_DUPLICATE_MAX_DISTANCE', 6),
        // Only the closest matches are flagged, so one widely shared image cannot create
        // a flag for every other copy (that grows quadratically).
        'duplicate_max_matches' => 25,
    ],

    // Verification files (Phase 17): proof sent for a shortlisted entry. Checked by
    // extension (browsers rarely know RAW MIME types); stored under verification/,
    // never processed into public images — only a thumbnail when the file is a
    // JPEG/PNG/TIFF.
    'verification' => [
        'max_bytes' => (int) env('UPLOADS_VERIFICATION_MAX_MB', 400) * 1024 * 1024,
        'max_files' => 20,
        'extensions' => [
            'jpg', 'jpeg', 'png', 'tif', 'tiff', 'heic',
            // RAW
            'dng', 'cr2', 'cr3', 'crw', 'nef', 'nrw', 'arw', 'srf', 'sr2', 'raf', 'orf', 'rw2', 'pef', 'srw', 'x3f', '3fr', 'iiq', 'erf', 'mos', 'kdc', 'rwl',
            // Releases and other documents
            'pdf',
        ],
    ],

    // MIME type => file extension of the stored original.
    'extensions' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/tiff' => 'tif',
    ],

];
