<?php

namespace App\Enums;

enum EmailStatus: string
{
    case Sent = 'sent';
    case Suppressed = 'suppressed';
    case OptedOut = 'opted_out';
    case Disabled = 'disabled';
    case Bounced = 'bounced';
    case Complained = 'complained';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Sent',
            self::Suppressed => 'Suppressed',
            self::OptedOut => 'Opted out',
            self::Disabled => 'Template off',
            self::Bounced => 'Bounced',
            self::Complained => 'Spam complaint',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Sent => 'green',
            self::Suppressed, self::Bounced, self::Complained => 'red',
            self::OptedOut, self::Disabled => 'gray',
        };
    }
}
