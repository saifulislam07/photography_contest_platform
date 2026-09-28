<?php

/*
| Email delivery and scheduled notifications (Phase 12). Templates themselves
| are edited in Admin → Emails; this file holds timing and delivery limits.
*/

return [

    // Sends per minute across all mail workers; match your provider's limit.
    // Queued mail over the limit is released and retried a little later.
    'rate_limit_per_minute' => (int) env('MAIL_RATE_LIMIT_PER_MINUTE', 600),

    // How long a queued email may keep retrying (rate limit, provider outage).
    'retry_for_hours' => 12,

    'reminders' => [
        // Hours before submissions close (end of the late phase).
        'deadline_offsets' => [168, 48, 24],

        // Hours before each price increase (start of the regular and late phases).
        'price_increase_offsets' => [72, 24],

        // An open cart with items and no payment gets one email after this many hours.
        'abandoned_cart_after_hours' => 24,
    ],

    // "Edition announced" mailing: recipients per queued batch job.
    'announcement_batch_size' => 200,

    'webhooks' => [
        // Shared secret: Postmark sends it as the HTTP basic-auth password
        // (https://postmark:SECRET@your-site/webhooks/mail/postmark); Mailgun
        // signs its webhooks with it (the "HTTP webhook signing key").
        'secret' => env('MAIL_WEBHOOK_SECRET'),

        // Mailgun signatures older than this are rejected (replay protection).
        'tolerance_seconds' => 300,
    ],

];
