<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An entry taking part in a round. `advanced_at` is set when it moves on to
 * the next round (Phase 17).
 *
 * @property Carbon|null $advanced_at
 * @property string|null $manual_decision include | exclude (admin override of the cut line)
 */
#[Fillable(['round_id', 'entry_id', 'advanced_from_round_id', 'advanced_at', 'manual_decision', 'decision_reason', 'decided_by', 'final_score', 'final_rank'])]
class RoundEntry extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['advanced_at' => 'datetime', 'final_score' => 'float', 'final_rank' => 'integer'];
    }

    /**
     * @return BelongsTo<JudgingRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(JudgingRound::class, 'round_id');
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
