<?php

namespace App\Models;

use App\Models\Concerns\SanitizesHtmlTranslations;
use Database\Factories\PrizeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A prize of an edition: per category, or overall when category_id is null.
 * cash_amount is in minor units of `currency`.
 */
#[Fillable(['category_id', 'title', 'rank', 'cash_amount', 'currency', 'description', 'sponsor_id', 'sort_order'])]
class Prize extends Model
{
    /** @use HasFactory<PrizeFactory> */
    use HasFactory, HasTranslations, LogsActivity, SanitizesHtmlTranslations;

    /** @var list<string> */
    public array $translatable = ['title', 'description'];

    protected function sanitizedHtmlAttributes(): array
    {
        return ['description'];
    }

    protected static function booted(): void
    {
        static::saving(function (Prize $prize) {
            if ($prize->cash_amount === null) {
                $prize->currency = null;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'cash_amount' => 'integer',
            'sort_order' => 'integer',
            'sponsor_id' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('prizes')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * The sponsor of a sponsor award (Phase 19).
     *
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function isOverall(): bool
    {
        return $this->category_id === null;
    }

    /**
     * e.g. "USD 1,500.00". Phase 10's Money value object will take over formatting.
     */
    public function formattedCash(): ?string
    {
        if ($this->cash_amount === null) {
            return null;
        }

        // Whole amounts without decimals ("USD 1,000"), otherwise two ("USD 1,000.50").
        $decimals = $this->cash_amount % 100 === 0 ? 0 : 2;

        return $this->currency.' '.number_format($this->cash_amount / 100, $decimals);
    }
}
