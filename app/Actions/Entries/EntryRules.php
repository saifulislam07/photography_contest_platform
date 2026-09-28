<?php

namespace App\Actions\Entries;

use App\Data\EntryData;
use App\Enums\AiDeclaration;
use App\Enums\CategoryType;
use App\Enums\EntryStatus;
use App\Enums\UploadStatus;
use App\Models\Category;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\Upload;
use App\Models\User;
use App\Services\Entries\AgePolicy;
use App\Services\Entries\EntryAllowance;
use Illuminate\Validation\ValidationException;

/**
 * Every rule an entry must follow. Drafts may be incomplete; `$complete` (adding to
 * the cart, or an entry already in it) also demands the full image count, the
 * editing declaration and room in the per-category allowance.
 *
 * Errors are keyed for the form: account, edition, category, images, ai_declaration,
 * editing_declaration_accepted, title.
 */
class EntryRules
{
    public function __construct(
        private readonly EntryAllowance $allowance,
        private readonly AgePolicy $age,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Category $category, EntryData $data, ?Entry $entry = null, bool $complete = false): void
    {
        $errors = [
            ...$this->edition($category),
            ...$this->account($user),
            ...$this->ageErrors($user, $category),
            ...($complete ? $this->allowanceErrors($user, $category, $entry) : []),
            ...$this->imageCount($category, $data, $complete),
            ...$this->uploads($user, $category, $data, $entry),
            ...$this->declarations($category, $data, $complete),
        ];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @return array<string, string>
     */
    private function edition(Category $category): array
    {
        $current = current_edition();

        if ($current === null || $current->id !== $category->edition_id || ! $current->acceptsSubmissions()) {
            return ['edition' => __('Entries are not being accepted right now.')];
        }

        if (! $category->is_active) {
            return ['category' => __('This category is not open for entries.')];
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    private function account(User $user): array
    {
        if (! $user->hasVerifiedEmail()) {
            return ['account' => __('Please verify your email address before entering.')];
        }

        if (blank($user->country)) {
            return ['account' => __('Please add your country to your profile before entering.')];
        }

        return [];
    }

    /**
     * Date of birth, minimum age and youth age range (App\Services\Entries\AgePolicy).
     *
     * @return array<string, string>
     */
    private function ageErrors(User $user, Category $category): array
    {
        return $this->account($user) === [] && $this->edition($category) === [] ? $this->age->errors($user, $category) : [];
    }

    /**
     * @return array<string, string>
     */
    private function allowanceErrors(User $user, Category $category, ?Entry $entry): array
    {
        // An entry already counted (in the cart or submitted) does not need a new slot.
        if ($entry !== null && in_array($entry->status, EntryStatus::countingTowardsLimit(), true)) {
            return [];
        }

        return $this->allowance->remaining($user, $category, $entry) > 0
            ? []
            : ['category' => trans_choice('You can enter at most :count entry in this category.|You can enter at most :count entries in this category.', $category->max_entries_per_user, ['count' => $category->max_entries_per_user])];
    }

    /**
     * @return array<string, string>
     */
    private function imageCount(Category $category, EntryData $data, bool $complete): array
    {
        $rules = $category->uploadRules();
        $count = count($data->images);
        $min = $rules->minImages();
        $max = $rules->maxImages();

        if ($count > $max) {
            return ['images' => trans_choice('An entry in this category can have at most :count image.|An entry in this category can have at most :count images.', $max, ['count' => $max])];
        }

        if ($complete && $count < $min) {
            return ['images' => $min === $max && $min === 1
                ? __('Add the image for this entry.')
                : __('A series in this category needs :min to :max images.', ['min' => $min, 'max' => $max])];
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    private function uploads(User $user, Category $category, EntryData $data, ?Entry $entry): array
    {
        $ids = $data->uploadIds();

        if ($ids === []) {
            return [];
        }

        if (count($ids) !== count(array_unique($ids))) {
            return ['images' => __('The same image was added twice.')];
        }

        $uploads = Upload::query()->whereKey($ids)->get()->keyBy('id');

        foreach ($ids as $id) {
            $upload = $uploads->get($id);

            // Someone else's upload is reported as missing: never confirm it exists.
            if ($upload === null || ! $upload->isOwnedBy($user)) {
                return ['images' => __('One of the images could not be found.')];
            }

            if ($upload->status !== UploadStatus::Ready) {
                return ['images' => __('":name" is not ready yet. Wait until it has been processed.', ['name' => $upload->original_name])];
            }

            // Uploads are checked against one category's rules when processed.
            if ($upload->edition_id !== $category->edition_id || $upload->category_id !== $category->id) {
                return ['images' => __('":name" was uploaded for a different category. Upload it again here.', ['name' => $upload->original_name])];
            }
        }

        $taken = EntryImage::query()
            ->whereIn('upload_id', $ids)
            ->when($entry?->exists, fn ($query) => $query->where('entry_id', '!=', $entry?->id))
            ->exists();

        return $taken ? ['images' => __('An image can be used in one entry only.')] : [];
    }

    /**
     * @return array<string, string>
     */
    private function declarations(Category $category, EntryData $data, bool $complete): array
    {
        $errors = [];

        if (! in_array($data->aiDeclaration, AiDeclaration::allowedFor($category->allows_ai_assisted), true)) {
            $errors['ai_declaration'] = __('This category does not accept AI-assisted or generated images.');
        }

        if ($complete && ! $data->editingDeclarationAccepted) {
            $errors['editing_declaration_accepted'] = __('Please confirm that your entry follows the editing rules.');
        }

        if ($complete && $category->type === CategoryType::Series && blank($data->title)) {
            $errors['title'] = __('Give your series a title.');
        }

        return $errors;
    }
}
