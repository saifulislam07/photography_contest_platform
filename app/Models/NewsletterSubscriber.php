<?php

namespace App\Models;

use App\Models\Concerns\HasDoubleOptIn;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $confirmation_sent_at
 * @property Carbon|null $unsubscribed_at
 */
#[Fillable(['email', 'locale', 'source'])]
#[Hidden(['token'])]
class NewsletterSubscriber extends Model
{
    use HasDoubleOptIn;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'confirmation_sent_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    /**
     * Confirmed and not unsubscribed — who may receive newsletters.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('confirmed_at')->whereNull('unsubscribed_at');
    }

    public function isActive(): bool
    {
        return $this->confirmed_at !== null && $this->unsubscribed_at === null;
    }

    /**
     * Permanent signed link for every newsletter email (no expiry).
     */
    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('newsletter.unsubscribe', ['subscriber' => $this->id]);
    }
}
