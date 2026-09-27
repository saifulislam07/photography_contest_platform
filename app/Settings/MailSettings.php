<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * SMTP server set from the admin. Applied at runtime by App\Services\MailConfigurator;
 * when use_custom is false the MAIL_* values from .env stay in charge.
 */
class MailSettings extends Settings
{
    public const SCHEMES = ['' => 'STARTTLS / none (port 587, 25, 2525)', 'smtps' => 'SSL/TLS (port 465)'];

    public bool $use_custom;

    public ?string $host;

    public int $port;

    /** null (STARTTLS when offered) or "smtps" (implicit TLS). */
    public ?string $scheme;

    public ?string $username;

    /** Stored encrypted with APP_KEY. */
    public ?string $password;

    public ?string $from_address;

    public ?string $from_name;

    public static function group(): string
    {
        return 'mail';
    }

    /**
     * @return list<string>
     */
    public static function encrypted(): array
    {
        return ['password'];
    }
}
