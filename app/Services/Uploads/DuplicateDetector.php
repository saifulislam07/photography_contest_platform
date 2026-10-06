<?php

namespace App\Services\Uploads;

use App\Models\ImageHash;
use App\Models\Upload;
use App\Models\UploadDuplicate;
use Illuminate\Support\Facades\DB;

/**
 * Finds earlier uploads of the same edition that are identical (same sha256) or
 * look the same (dHash within the configured Hamming distance). Flags only.
 */
class DuplicateDetector
{
    /**
     * @return int number of matches recorded
     */
    public function detect(Upload $upload, string $phash, string $sha256): int
    {
        $maxDistance = (int) config('uploads.processing.duplicate_max_distance');

        // BIT_COUNT(a ^ b) = Hamming distance, computed in MySQL on the unsigned 64-bit hashes.
        $matches = ImageHash::query()
            ->select(['upload_id', 'user_id', 'sha256'])
            ->selectRaw('BIT_COUNT(phash ^ CAST(? AS UNSIGNED)) AS distance', [$phash])
            ->where('edition_id', $upload->edition_id)
            ->where('upload_id', '!=', $upload->id)
            ->where(fn ($query) => $query
                ->where('sha256', $sha256)
                ->orWhereRaw('BIT_COUNT(phash ^ CAST(? AS UNSIGNED)) <= ?', [$phash, $maxDistance]))
            ->orderBy('distance')
            ->limit((int) config('uploads.processing.duplicate_max_matches', 25))
            ->get();

        DB::transaction(function () use ($upload, $matches) {
            UploadDuplicate::query()->where('upload_id', $upload->id)->delete();

            foreach ($matches as $match) {
                /** @var ImageHash&object{distance: int} $match */
                UploadDuplicate::create([
                    'upload_id' => $upload->id,
                    'matched_upload_id' => $match->upload_id,
                    'distance' => (int) $match->getAttribute('distance'),
                    'exact' => $match->sha256 === $upload->sha256,
                    'same_user' => (int) $match->user_id === $upload->user_id,
                ]);
            }
        });

        return $matches->count();
    }
}
