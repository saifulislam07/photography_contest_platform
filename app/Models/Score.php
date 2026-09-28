<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A judge's verdict on an entry in a round: a value (scale score, 1/0 for
 * yes/no, or rank position), an optional comment and a flag for the chair.
 * Editable while the round is open.
 */
#[Fillable(['round_id', 'judge_id', 'entry_id', 'value', 'comment', 'flagged', 'client_revision'])]
class Score extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'integer', 'flagged' => 'boolean', 'client_revision' => 'integer'];
    }

    /**
     * @return BelongsTo<JudgingRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(JudgingRound::class, 'round_id');
    }

    /**
     * @return BelongsTo<Judge, $this>
     */
    public function judge(): BelongsTo
    {
        return $this->belongsTo(Judge::class);
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
