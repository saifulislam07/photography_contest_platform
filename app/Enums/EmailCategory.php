<?php

namespace App\Enums;

/**
 * Why an email is sent. Transactional mail (receipts, confirmations, security)
 * is always sent; the others honour the matching notification preference and
 * carry a one-click unsubscribe link.
 */
enum EmailCategory: string
{
    case Transactional = 'transactional';
    case Reminders = 'reminders';
    case Results = 'results';
    case Marketing = 'marketing';

    public function label(): string
    {
        return match ($this) {
            self::Transactional => 'Transactional',
            self::Reminders => 'Reminders',
            self::Results => 'Results',
            self::Marketing => 'Announcements & marketing',
        };
    }

    public function isTransactional(): bool
    {
        return $this === self::Transactional;
    }

    /**
     * The key in User::NOTIFICATION_DEFAULTS, or null when opt-out is impossible.
     */
    public function preferenceKey(): ?string
    {
        return $this->isTransactional() ? null : $this->value;
    }

    /**
     * @return list<self>
     */
    public static function optional(): array
    {
        return [self::Reminders, self::Results, self::Marketing];
    }
}
