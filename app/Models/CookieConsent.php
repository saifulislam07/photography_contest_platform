<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A visitor's cookie choice, kept as proof of consent. The browser cookie
 * (App\Services\Privacy\CookieConsentManager::COOKIE) is what the site reads.
 *
 * @property list<string> $categories
 * @property Carbon|null $created_at
 */
#[Fillable(['consent_id', 'user_id', 'categories', 'ip_hash', 'user_agent'])]
class CookieConsent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['categories' => 'array'];
    }
}
