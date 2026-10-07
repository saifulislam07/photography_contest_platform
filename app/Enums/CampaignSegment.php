<?php

namespace App\Enums;

/**
 * Who a newsletter campaign goes to (App\Services\Marketing\CampaignAudience).
 */
enum CampaignSegment: string
{
    case Subscribers = 'subscribers';
    case LapsedEntrants = 'lapsed_entrants';
    case UnpaidCarts = 'unpaid_carts';
    case Country = 'country';
    case Category = 'category';

    public function label(): string
    {
        return match ($this) {
            self::Subscribers => 'All newsletter subscribers',
            self::LapsedEntrants => 'Last edition’s entrants who have not entered this one',
            self::UnpaidCarts => 'Accounts with an unpaid cart',
            self::Country => 'Accounts in chosen countries',
            self::Category => 'Accounts that entered chosen categories',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Subscribers => 'Everyone who confirmed the newsletter sign-up.',
            self::LapsedEntrants => 'Submitted an entry in the previous edition, none yet in the active one.',
            self::UnpaidCarts => 'Entries waiting in an open cart of the active edition.',
            self::Country => 'Photographer accounts registered in the countries you pick.',
            self::Category => 'Photographers with a submitted entry in the categories you pick.',
        };
    }
}
