<?php

namespace App\Services;

use App\Settings\MailSettings;
use Illuminate\Contracts\Config\Repository;
use Throwable;

/**
 * Points the default mailer at the SMTP server saved in the admin (MailSettings).
 * Runs once, when the mail manager is built (mailers are created lazily after that), so it costs nothing on requests
 * that send no mail. Long-running queue workers pick up changes after
 * `php artisan queue:restart` (or `horizon:terminate`).
 */
class MailConfigurator
{
    public function __construct(private readonly Repository $config)
    {
        //
    }

    public function apply(): void
    {
        try {
            $settings = app(MailSettings::class);
        } catch (Throwable) {
            return; // settings not migrated yet (fresh install)
        }

        if (! $settings->use_custom || blank($settings->host)) {
            return;
        }

        $this->config->set('mail.default', 'smtp');
        $this->config->set('mail.mailers.smtp', array_merge((array) $this->config->get('mail.mailers.smtp'), [
            'transport' => 'smtp',
            'scheme' => $settings->scheme ?: null,
            'host' => $settings->host,
            'port' => $settings->port,
            'username' => $settings->username,
            'password' => $settings->password,
        ]));

        if (filled($settings->from_address)) {
            $this->config->set('mail.from', [
                'address' => $settings->from_address,
                'name' => $settings->from_name ?: $this->config->get('mail.from.name'),
            ]);
        }
    }
}
