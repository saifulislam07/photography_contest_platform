<?php

namespace App\Models;

use App\Enums\UploadStatus;
use Database\Factories\UploadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One uploaded original. The id (UUID) is the only thing used in storage keys —
 * never the user's file name.
 *
 * @property UploadStatus $status
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $attached_at
 */
#[Fillable(['user_id', 'edition_id', 'category_id', 'disk', 'path', 'original_name', 'declared_mime', 'declared_size'])]
#[Hidden(['s3_upload_id'])]
class Upload extends Model
{
    /** @use HasFactory<UploadFactory> */
    use HasFactory, HasUuids;

    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => UploadStatus::class,
            'declared_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'meta' => 'array',
            'attached_at' => 'datetime',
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

    /**
     * The entry image using this upload, if any (an upload is used once).
     *
     * @return HasOne<EntryImage, $this>
     */
    public function entryImage(): HasOne
    {
        return $this->hasOne(EntryImage::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeUnattached(Builder $query): void
    {
        $query->whereNull('attached_at');
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }

    /**
     * originals/{edition_year}/{user_id}/{uuid}.{ext}
     */
    public static function originalKey(int $editionYear, int $userId, string $uuid, string $extension): string
    {
        return "originals/{$editionYear}/{$userId}/{$uuid}.{$extension}";
    }

    /**
     * Shape returned to the uploader (no storage internals).
     *
     * @return array<string, mixed>
     */
    public function toClientArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'originalName' => $this->original_name,
            'rejectionReason' => $this->rejection_reason,
            'width' => $this->width,
            'height' => $this->height,
        ];
    }
}
