<?php

namespace App\Models;

use App\Enums\ExportType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A CSV/XLSX file built on the queue for one staff member. Stored on the
 * private disk; downloadable only by its owner; pruned after 7 days.
 *
 * @property ExportType $type
 * @property array<string, mixed>|null $filters
 * @property Carbon|null $completed_at
 */
#[Fillable(['user_id', 'type', 'format', 'filters', 'status', 'disk', 'path', 'rows', 'error', 'completed_at'])]
class Export extends Model
{
    use HasUuids, Prunable;

    public const KEEP_DAYS = 7;

    /** Private disk for the files. */
    public const DISK = 'local';

    public const FORMATS = ['csv' => 'CSV', 'xlsx' => 'Excel (XLSX)'];

    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => ExportType::class,
            'filters' => 'array',
            'rows' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    /**
     * The file goes with the row.
     */
    protected function pruning(): void
    {
        if ($this->disk !== null && $this->path !== null) {
            Storage::disk($this->disk)->delete($this->path);
        }
    }

    public function isReady(): bool
    {
        return $this->status === 'ready' && $this->path !== null;
    }

    public function filename(): string
    {
        $range = collect([$this->filters['from'] ?? null, $this->filters['to'] ?? null])->filter()->implode('_');

        return str_replace('_', '-', $this->type->value).($range !== '' ? "_{$range}" : '').'.'.$this->format;
    }
}
