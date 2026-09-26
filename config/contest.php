<?php

/*
| Contest-wide settings that are code/config, not admin-editable.
*/

return [

    // Currencies an edition can charge in (ISO 4217). Pricing arrives in Phase 10.
    'currencies' => ['USD', 'BDT'],

    // Suggested timezones for the edition form (any valid IANA zone is accepted).
    'suggested_timezones' => ['Asia/Dhaka', 'UTC', 'Europe/London', 'America/New_York', 'Asia/Kolkata', 'Asia/Singapore'],

    // Enabled content locales (code => name). English is the default; Phase 5 adds the switcher.
    'locales' => [
        'en' => 'English',
    ],

    // Image types a category may accept (MIME => label shown to entrants).
    'upload_mimes' => [
        'image/jpeg' => 'JPEG',
        'image/png' => 'PNG',
        'image/tiff' => 'TIFF',
    ],

    // Defaults for a new category.
    'category_defaults' => [
        'allowed_mimes' => ['image/jpeg'],
        'min_long_edge_px' => 1920,
        'max_file_mb' => 50,
        'max_entries_per_user' => 10,
    ],

];
