<?php

namespace App\Models;

use App\Enums\ResultStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A prize given to an entry, with the jury's citation. One entry per prize; an
 * entry may hold several awards only when the edition allows it.
 *
 * @property ResultStage $level winner or honorable_mention
 */
#[Fillable(['edition_id', 'prize_id', 'entry_id', 'level', 'citation', 'sort_order'])]
class Award extends Model
{
    use HasTranslations, LogsActivity;

    /** @var list<string> */
    public array $translatable = ['citation'];

    protected $attributes = ['level' => 'winner'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['level' => ResultStage::class, 'sort_order' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('results')->logOnly(['prize_id', 'entry_id', 'level', 'citation'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<Prize, $this>
     */
    public function prize(): BelongsTo
    {
        return $this->belongsTo(Prize::class);
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /**
     * @return HasOne<PrizePayout, $this>
     */
    public function payout(): HasOne
    {
        return $this->hasOne(PrizePayout::class);
    }

    public function title(): string
    {
        return (string) $this->prize->title;
    }
}
