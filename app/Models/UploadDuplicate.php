<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A possible duplicate: `upload_id` looks like `matched_upload_id` (processed earlier).
 * Flag only — staff decide in Phase 13.
 *
 * @property Carbon|null $reviewed_at
 */
#[Fillable(['upload_id', 'matched_upload_id', 'distance', 'exact', 'same_user'])]
class UploadDuplicate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['distance' => 'integer', 'exact' => 'boolean', 'same_user' => 'boolean', 'reviewed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Upload, $this>
     */
    public function upload(): BelongsTo
    {
        return $this->belongsTo(Upload::class);
    }

    /**
     * @return BelongsTo<Upload, $this>
     */
    public function matchedUpload(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'matched_upload_id');
    }
}
