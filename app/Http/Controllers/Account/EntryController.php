<?php

namespace App\Http\Controllers\Account;

use App\Actions\Entries\AddEntryToCart;
use App\Actions\Entries\DeleteEntry;
use App\Actions\Entries\SaveEntry;
use App\Enums\AiDeclaration;
use App\Enums\EntryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\EntryRequest;
use App\Models\Category;
use App\Models\Entry;
use App\Models\User;
use App\Services\Entries\EntryAllowance;
use App\Services\Entries\EntryPresenter;
use App\Services\PublicCategories;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My Entries, and the entry builder (new / edit).
 */
class EntryController extends Controller
{
    public function __construct(
        private readonly EntryPresenter $presenter,
        private readonly EntryAllowance $allowance,
    ) {
        //
    }

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $edition = current_edition();

        $entries = Entry::query()
            ->where('user_id', $user->id)
            ->when($edition, fn ($query) => $query->where('edition_id', $edition?->id))
            ->with('category', 'images.upload')
            ->latest('updated_at')
            ->get();

        seo()->title(__('My Entries'))->noindex();

        return Inertia::render('User/Entries/Index', [
            'entries' => $this->presenter->list($user, $entries),
            'statuses' => collect(EntryStatus::cases())->map(fn (EntryStatus $status) => ['value' => $status->value, 'label' => __($status->label())])->all(),
            'acceptsSubmissions' => $edition?->acceptsSubmissions() ?? false,
        ]);
    }

    public function create(Request $request, PublicCategories $categories): Response
    {
        $user = $this->user($request);
        $edition = current_edition();

        seo()->title(__('New entry'))->noindex();

        return Inertia::render('User/Entries/Form', [
            'entry' => null,
            'categories' => $edition?->acceptsSubmissions()
                ? $categories->categories()->map(fn (Category $category) => $this->categoryOption($user, $category))->values()->all()
                : [],
            'preselect' => $request->integer('category') ?: null,
            'available' => (object) [],
            'blockers' => $this->blockers($user),
        ]);
    }

    public function store(EntryRequest $request, SaveEntry $save, AddEntryToCart $addToCart): RedirectResponse
    {
        $user = $this->user($request);
        $category = Category::query()->findOrFail($request->integer('category_id'));

        $entry = $save->handle($user, $category, $request->toData());

        return $this->afterSave($request, $user, $entry, $addToCart);
    }

    public function edit(Request $request, Entry $entry): Response
    {
        $user = $this->user($request);
        abort_unless($entry->isOwnedBy($user), 404);

        $entry->load('category', 'images.upload');

        seo()->title(__('Edit entry'))->noindex();

        return Inertia::render('User/Entries/Form', [
            'entry' => $this->presenter->entry($user, $entry),
            'categories' => [$this->categoryOption($user, $entry->category, $entry)],
            'preselect' => $entry->category_id,
            'available' => [$entry->category_id => $this->presenter->availableUploads($user, $entry->category, $entry)],
            'blockers' => $this->blockers($user),
        ]);
    }

    public function update(EntryRequest $request, Entry $entry, SaveEntry $save, AddEntryToCart $addToCart): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($entry->isOwnedBy($user), 404);

        $entry = $save->handle($user, $entry->category()->firstOrFail(), $request->toData(), $entry);

        return $this->afterSave($request, $user, $entry, $addToCart);
    }

    public function destroy(Request $request, Entry $entry, DeleteEntry $delete): RedirectResponse
    {
        $delete->handle($this->user($request), $entry);

        return to_route('account.entries.index')->with('status', 'entry-deleted');
    }

    /**
     * Images already uploaded for a category that are not used yet (stepper step 2).
     */
    public function available(Request $request, Category $category): JsonResponse
    {
        return response()->json(['uploads' => $this->presenter->availableUploads($this->user($request), $category)]);
    }

    private function afterSave(EntryRequest $request, User $user, Entry $entry, AddEntryToCart $addToCart): RedirectResponse
    {
        if ($request->boolean('add_to_cart') && $entry->status === EntryStatus::Draft) {
            // The draft is kept even when it cannot go into the cart yet.
            try {
                $addToCart->handle($user, $entry);
            } catch (ValidationException $e) {
                return to_route('account.entries.edit', $entry)->withErrors($e->errors())->with('status', 'entry-saved');
            }

            return to_route('account.cart')->with('status', 'entry-added-to-cart');
        }

        return to_route('account.entries.index')->with('status', 'entry-saved');
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryOption(User $user, Category $category, ?Entry $entry = null): array
    {
        $rules = $category->uploadRules();

        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'type' => $category->type->value,
            'typeLabel' => __($category->type->label()),
            'description' => $category->description,
            'isMonochrome' => $category->color_mode->value === 'monochrome',
            'isYouth' => $category->is_youth,
            'minImages' => $rules->minImages(),
            'maxImages' => $rules->maxImages(),
            'maxEntries' => $category->max_entries_per_user,
            'remaining' => $this->allowance->remaining($user, $category, $entry),
            'upload' => $rules->toArray(),
            'aiOptions' => collect(AiDeclaration::allowedFor($category->allows_ai_assisted))
                ->map(fn (AiDeclaration $option) => ['value' => $option->value, 'label' => __($option->label())])->all(),
        ];
    }

    /**
     * Account problems that stop the user from entering at all.
     *
     * @return list<array{message: string, href: string, action: string}>
     */
    private function blockers(User $user): array
    {
        $blockers = [];

        if (! $user->hasVerifiedEmail()) {
            $blockers[] = ['message' => __('Please verify your email address before entering.'), 'href' => route('verification.notice'), 'action' => __('Verify email')];
        }

        if (blank($user->country)) {
            $blockers[] = ['message' => __('Please add your country to your profile before entering.'), 'href' => route('account.profile'), 'action' => __('Edit profile')];
        }

        return $blockers;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
