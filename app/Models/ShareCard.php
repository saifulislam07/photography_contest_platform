<?php

namespace App\Models;

use App\Enums\ShareCardType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A generated share image of an entry (Phase 24): "I entered", "Shortlisted" or "Winner",
 * square (1080 × 1080) or landscape (1200 × 630), on the public disk under an unguessable path.
 *
 * @property ShareCardType $type
 */
class ShareCard extends Model
{
    public const FORMATS = ['square' => [1080, 1080], 'landscape' => [1200, 630]];

    /** Written only by App\Jobs\GenerateShareCards. */
    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['type' => ShareCardType::class];
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
