<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 64-bit perceptual hash (dHash) of an upload. `phash` is kept as an unsigned
 * decimal string: PHP integers are signed, MySQL's column is BIGINT UNSIGNED.
 */
#[Fillable(['upload_id', 'edition_id', 'user_id', 'phash', 'sha256'])]
class ImageHash extends Model
{
    /**
     * @return BelongsTo<Upload, $this>
     */
    public function upload(): BelongsTo
    {
        return $this->belongsTo(Upload::class);
    }
}
