<?php

namespace App\Actions\Entries;

use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a draft. Its images are released so they can be used in another entry
 * (unused uploads are cleaned up later by uploads:cleanup).
 */
class DeleteEntry
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user, Entry $entry): void
    {
        abort_unless($entry->isOwnedBy($user), 404);

        if ($entry->status !== EntryStatus::Draft) {
            throw ValidationException::withMessages(['entry' => __('Only drafts can be deleted. Remove the entry from the cart first.')]);
        }

        DB::transaction(function () use ($entry) {
            $uploadIds = $entry->images()->pluck('upload_id')->all();

            // Hard-delete the image rows: upload_id is unique, so a soft-deleted
            // entry must not keep holding its uploads.
            $entry->images()->delete();
            Upload::query()->whereKey($uploadIds)->update(['attached_at' => null]);

            $entry->delete();
        });
    }
}
