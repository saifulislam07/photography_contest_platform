<?php

namespace App\Enums;

/**
 * Why a coupon cannot be applied. message() is shown to the photographer.
 */
enum CouponRejection: string
{
    case NotFound = 'not_found';
    case Inactive = 'inactive';
    case NotStarted = 'not_started';
    case Expired = 'expired';
    case UsedUp = 'used_up';
    case UsedByUser = 'used_by_user';
    case MinEntries = 'min_entries';
    case Categories = 'categories';
    case Country = 'country';
    case FirstTimeOnly = 'first_time_only';
    case ReturningOnly = 'returning_only';
    case Currency = 'currency';
    case EarlyBird = 'early_bird';
    case NothingToDiscount = 'nothing_to_discount';

    /**
     * @param  array<string, string|int>  $replace
     */
    public function message(array $replace = []): string
    {
        return __(match ($this) {
            self::NotFound => 'We don’t recognise this code. Check it and try again.',
            self::Inactive => 'This code is no longer active.',
            self::NotStarted => 'This code can be used from :date.',
            self::Expired => 'This code expired on :date.',
            self::UsedUp => 'This code has already been used the maximum number of times.',
            self::UsedByUser => 'You have already used this code.',
            self::MinEntries => 'This code needs at least :count entries in your cart.',
            self::Categories => 'This code is only valid for: :categories.',
            self::Country => 'This code is not valid for your country.',
            self::FirstTimeOnly => 'This code is for first-time entrants only.',
            self::ReturningOnly => 'This code is for photographers who entered a previous edition.',
            self::Currency => 'This code can only be used when paying in :currency.',
            self::EarlyBird => 'This code can’t be combined with early-bird prices. It will work once regular prices start.',
            self::NothingToDiscount => 'There is nothing in your cart this code can be applied to.',
        }, $replace);
    }
}
