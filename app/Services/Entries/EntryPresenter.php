<?php

namespace App\Services\Entries;

use App\Enums\EntryStatus;
use App\Models\Appeal;
use App\Models\Category;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\Upload;
use App\Models\UploadDuplicate;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\Uploads\PrivateMediaUrls;
use Illuminate\Support\Collection;

/**
 * Shapes entries and uploads for the user panel (Inertia). Thumbnails are short-lived
 * signed URLs issued through PrivateMediaUrls (owner check included).
 */
class EntryPresenter
{
    public function __construct(private readonly PrivateMediaUrls $urls)
    {
        //
    }

    /**
     * @param  Collection<int, Entry>  $entries  with category and images.upload loaded
     * @return list<array<string, mixed>>
     */
    public function list(User $user, Collection $entries): array
    {
        $flagged = $this->ownDuplicateUploadIds($entries);
        $ids = $entries->map(fn (Entry $entry) => $entry->id)->all();
        $verifications = VerificationRequest::query()->whereIn('entry_id', $ids)->latest('id')->get()->unique('entry_id')->keyBy('entry_id');
        $appeals = Appeal::query()->whereIn('entry_id', $ids)->get()->keyBy('entry_id');
        $appealDays = (int) config('contest.appeal_days', 14);

        return $entries->map(function (Entry $entry) use ($user, $flagged, $verifications, $appeals, $appealDays) {
            $verification = $verifications[$entry->id] ?? null;
            $appeal = $appeals[$entry->id] ?? null;
            $appealUntil = $entry->status === EntryStatus::Disqualified && $entry->moderated_at ? $entry->moderated_at->copy()->addDays($appealDays) : null;

            return [
                ...$this->entry($user, $entry),
                'duplicateOfOwn' => $entry->images->contains(fn (EntryImage $image) => in_array($image->upload_id, $flagged, true)),
                'moderationReason' => in_array($entry->status, [EntryStatus::Rejected, EntryStatus::Disqualified], true) ? $entry->rejection_reason : null,
                'verification' => $verification && $verification->status->isOpen() ? [
                    'url' => route('account.verification.show', $verification),
                    'status' => $verification->status->value,
                    'dueAt' => $verification->due_at->toIso8601ZuluString(),
                ] : null,
                'appeal' => $appeal ? ['status' => $appeal->status->value, 'statusLabel' => __($appeal->status->label())] : null,
                'appealUntil' => $appeal === null && $appealUntil?->isFuture() ? $appealUntil->toIso8601ZuluString() : null,
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function entry(User $user, Entry $entry): array
    {
        $images = $entry->images->map(fn (EntryImage $image) => [
            'uploadId' => $image->upload_id,
            'position' => $image->position,
            'title' => $image->title,
            'caption' => $image->caption,
            'location' => $image->location,
            'takenAt' => $image->taken_at?->toDateString(),
            'thumbUrl' => $image->upload ? $this->urls->url($user, $image->upload, 'thumb') : null,
            'width' => $image->upload?->width,
            'height' => $image->upload?->height,
        ])->values()->all();

        return [
            'id' => $entry->id,
            'code' => $entry->code,
            'title' => $entry->title ?: ($images[0]['title'] ?? null),
            'statement' => $entry->statement,
            'status' => $entry->status->value,
            'statusLabel' => __($entry->status->label()),
            'type' => $entry->type->value,
            'aiDeclaration' => $entry->ai_declaration->value,
            'editingDeclarationAccepted' => $entry->editing_declaration_accepted,
            'category' => [
                'id' => $entry->category->id,
                'name' => $entry->category->name,
                'slug' => $entry->category->slug,
            ],
            'images' => $images,
            'thumbUrl' => $images[0]['thumbUrl'] ?? null,
            'updatedAt' => $entry->updated_at?->toIso8601ZuluString(),
            'canEdit' => $entry->status->imagesEditable() || $entry->status === EntryStatus::Submitted,
            'canDelete' => $entry->status === EntryStatus::Draft,
        ];
    }

    /**
     * The user's processed, not-yet-used uploads for a category (the "choose an
     * existing image" picker), plus the ones already in `$entry`.
     *
     * @return list<array<string, mixed>>
     */
    public function availableUploads(User $user, Category $category, ?Entry $entry = null): array
    {
        return Upload::query()
            ->where('user_id', $user->id)
            ->where('category_id', $category->id)
            ->where('status', 'ready')
            ->where(fn ($query) => $query
                ->whereDoesntHave('entryImage')
                ->when($entry, fn ($q) => $q->orWhereHas('entryImage', fn ($inner) => $inner->where('entry_id', $entry?->id))))
            ->latest()
            ->limit(60)
            ->get()
            ->map(fn (Upload $upload) => $this->upload($user, $upload))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function upload(User $user, Upload $upload): array
    {
        return [
            'id' => $upload->id,
            'originalName' => $upload->original_name,
            'width' => $upload->width,
            'height' => $upload->height,
            'thumbUrl' => $this->urls->url($user, $upload, 'thumb'),
            'takenAt' => isset($upload->meta['taken_at']) ? substr((string) $upload->meta['taken_at'], 0, 10) : null,
        ];
    }

    /**
     * Uploads flagged as near/exact duplicates of another upload by the same user.
     *
     * @param  Collection<int, Entry>  $entries
     * @return list<string>
     */
    private function ownDuplicateUploadIds(Collection $entries): array
    {
        $ids = $entries->flatMap(fn (Entry $entry) => $entry->images->pluck('upload_id'))->all();

        if ($ids === []) {
            return [];
        }

        return UploadDuplicate::query()
            ->where('same_user', true)
            ->where(fn ($query) => $query->whereIn('upload_id', $ids)->orWhereIn('matched_upload_id', $ids))
            ->get(['upload_id', 'matched_upload_id'])
            ->flatMap(fn (UploadDuplicate $duplicate) => [$duplicate->upload_id, $duplicate->matched_upload_id])
            ->intersect($ids)
            ->values()
            ->all();
    }
}
