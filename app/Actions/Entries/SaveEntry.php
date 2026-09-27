<?php

namespace App\Actions\Entries;

use App\Data\EntryData;
use App\Data\EntryImageData;
use App\Enums\EntryStatus;
use App\Models\Category;
use App\Models\Entry;
use App\Models\Upload;
use App\Models\User;
use App\Services\Entries\EntryCodeGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates an entry (as a draft unless it is already in the cart).
 *
 * The list order of the images is the series order. Images can be changed while an
 * entry is a draft or in the cart; after submission only titles, captions and the
 * statement may change, and only if the edition allows it before entries close.
 */
class SaveEntry
{
    public function __construct(
        private readonly EntryRules $rules,
        private readonly EntryCodeGenerator $codes,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Category $category, EntryData $data, ?Entry $entry = null): Entry
    {
        if ($entry !== null) {
            abort_unless($entry->isOwnedBy($user) && $entry->category_id === $category->id, 404);

            if (! $entry->status->imagesEditable()) {
                return $this->updateSubmittedMetadata($entry, $data);
            }
        }

        // An entry in the cart must stay complete.
        $this->rules->handle($user, $category, $data, $entry, complete: $entry?->status === EntryStatus::InCart);

        return DB::transaction(function () use ($user, $category, $data, $entry) {
            if ($entry === null) {
                $entry = new Entry;
                $entry->forceFill([
                    'edition_id' => $category->edition_id,
                    'user_id' => $user->id,
                    'category_id' => $category->id,
                    'type' => $category->type,
                    'code' => $this->codes->generate($category->edition()->firstOrFail()),
                ]);
            }

            $entry->fill([
                'title' => $data->title,
                'statement' => $entry->isSeries() ? $data->statement : null,
                'ai_declaration' => $data->aiDeclaration,
                'editing_declaration_accepted' => $data->editingDeclarationAccepted,
            ])->save();

            $this->syncImages($entry, $data);

            return $entry->load('images');
        });
    }

    private function syncImages(Entry $entry, EntryData $data): void
    {
        $previous = $entry->images()->pluck('upload_id')->all();
        $current = $data->uploadIds();

        // Re-create the rows: simplest way to apply a new order without clashing
        // on the unique upload_id while positions move around.
        $entry->images()->delete();

        foreach ($data->images as $index => $image) {
            $entry->images()->create([
                'upload_id' => $image->uploadId,
                'position' => $index + 1,
                'title' => $image->title,
                'caption' => $image->caption,
                'location' => $image->location,
                'taken_at' => $image->takenAt,
            ]);
        }

        // Uploads in an entry are kept; released ones fall back to the cleanup timer.
        Upload::query()->whereKey(array_diff($current, $previous))->update(['attached_at' => now()]);
        Upload::query()->whereKey(array_diff($previous, $current))->update(['attached_at' => null]);
    }

    /**
     * @throws ValidationException
     */
    private function updateSubmittedMetadata(Entry $entry, EntryData $data): Entry
    {
        $entry->loadMissing('edition', 'images');
        $current = current_edition();
        $editable = $entry->status === EntryStatus::Submitted
            && $entry->edition->settings->entriesEditableAfterSubmission
            && $current?->id === $entry->edition_id
            && $current->acceptsSubmissions();

        if (! $editable) {
            throw ValidationException::withMessages(['entry' => __('This entry can no longer be changed.')]);
        }

        if ($data->uploadIds() !== $entry->images->pluck('upload_id')->all()) {
            throw ValidationException::withMessages(['images' => __('Images of a submitted entry cannot be replaced or reordered.')]);
        }

        return DB::transaction(function () use ($entry, $data) {
            $entry->fill([
                'title' => $data->title,
                'statement' => $entry->isSeries() ? $data->statement : null,
            ])->save();

            $byUpload = collect($data->images)->keyBy(fn (EntryImageData $image) => $image->uploadId);

            foreach ($entry->images as $image) {
                $input = $byUpload->get($image->upload_id);
                $image->update([
                    'title' => $input?->title,
                    'caption' => $input?->caption,
                    'location' => $input?->location,
                    'taken_at' => $input?->takenAt,
                ]);
            }

            return $entry->load('images');
        });
    }
}
