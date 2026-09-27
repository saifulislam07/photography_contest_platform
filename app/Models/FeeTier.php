<?php

namespace App\Models;

use App\Data\Money;
use App\Enums\EditionPhase;
use App\Enums\PricingModel;
use Database\Factories\FeeTierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Entry fees of an edition for one price period (early bird, regular, late),
 * either the default for all categories or an override for one category.
 *
 * @property EditionPhase $phase
 * @property PricingModel $pricing_model
 * @property array<string, array<string, int>> $prices currency => key => minor units
 */
#[Fillable(['phase', 'category_id', 'pricing_model', 'prices'])]
class FeeTier extends Model
{
    /** @use HasFactory<FeeTierFactory> */
    use HasFactory, LogsActivity;

    /** Phases that have prices. */
    public const PHASES = [EditionPhase::EarlyBird, EditionPhase::Regular, EditionPhase::Late];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'phase' => EditionPhase::class,
            'pricing_model' => PricingModel::class,
            'prices' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('pricing')
            ->logOnly(['phase', 'category_id', 'pricing_model', 'prices'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supportsCurrency(string $currency): bool
    {
        return isset($this->prices[$currency]['first_entry']);
    }

    /**
     * A price key in a currency (bundle_size is a count, not money).
     */
    public function price(string $currency, string $key): Money
    {
        return new Money((int) ($this->prices[$currency][$key] ?? 0), $currency);
    }

    public function bundleSize(string $currency): int
    {
        return max(1, (int) ($this->prices[$currency]['bundle_size'] ?? 1));
    }
}
