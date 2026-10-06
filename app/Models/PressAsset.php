<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A file for journalists (logo pack, fact sheet, jury portraits …). The file stays on a
 * private disk; approved press get time-limited signed download links (Phase 21).
 */
#[Fillable(['edition_id', 'title', 'description', 'credit_line', 'license_note', 'sort_order', 'is_published'])]
class PressAsset extends Model
{
    use LogsActivity;

    /** Private disk for the files; previews of images go to the public disk. */
    public const DISK = 'local';

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['size' => 'integer', 'sort_order' => 'integer', 'is_published' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('press')->logOnly(['title', 'credit_line', 'license_note', 'is_published'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function previewUrl(): ?string
    {
        return $this->preview_path ? Storage::disk('public')->url($this->preview_path) : null;
    }

    public function humanSize(): string
    {
        return Number::fileSize($this->size, 1);
    }

    public function extension(): string
    {
        return strtoupper(pathinfo($this->original_name, PATHINFO_EXTENSION) ?: 'file');
    }
}
