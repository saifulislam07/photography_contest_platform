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

    // MIME type => file extension of the stored original.
    'extensions' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/tiff' => 'tif',
    ],

];
