<?php

/*
| Contest-wide settings that are code/config, not admin-editable.
*/

return [

    // Currencies an edition can charge in (ISO 4217).
    'currencies' => ['USD', 'BDT'],

    // Currency by the entrant's country (ISO 3166 alpha-2); everyone else pays
    // in the edition's default currency. Entrants may switch only if the edition
    // setting "allow currency switch" is on.
    'country_currencies' => [
        'BD' => 'BDT',
    ],

    // How long a pending checkout holds a coupon use (Phase 11 checkout).
    'coupon_reservation_minutes' => 60,

    // Entrants may appeal a disqualification once, within this many days of it.
    'appeal_days' => 14,

    // Suggested timezones for the edition form (any valid IANA zone is accepted).
    'suggested_timezones' => ['Asia/Dhaka', 'UTC', 'Europe/London', 'America/New_York', 'Asia/Kolkata', 'Asia/Singapore'],

    // Enabled locales (code => native name). The first is the default. The locale
    // switcher hides itself while only one is enabled. Add e.g. 'bn' => 'বাংলা'
    // together with lang/bn.json.
    'locales' => [
        'en' => 'English',
    ],

    // Slugs CMS pages may not use: pages live at /{slug}, next to these routes.
    'reserved_slugs' => [
        'admin', 'judge', 'user', 'login', 'logout', 'register', 'forgot-password', 'reset-password',
        'email', 'two-factor-challenge', 'auth', 'blog', 'locale', 'robots', 'sitemap', 'up', 'horizon',
        'storage', 'build', 'api', 'webhooks', 'guardian-consent', 'cookie-consent', 'impersonation', 'account', 'categories', 'prizes', 'jury', 'fees', 'faq', 'winners', 'sponsors',
        'verify', 'go', 'a', 'press', 'vote', 'dashboard', 'entries', 'cart', 'checkout',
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
