<?php

namespace App\Services\Gallery;

use App\Enums\EntryStatus;
use App\Enums\ResultStage;
use App\Models\Award;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\JuryMember;
use App\Models\User;
use App\Settings\GallerySettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Str;

/**
 * Everything the public winners gallery, archive, press page and home teaser show
 * (Phase 21). Only editions whose results are published, and only submitted entries
 * that reached the final or won an award, ever leave this class. A photographer's name,
 * country and bio are included only when their profile allows it.
 */
class WinnersGallery
{
    /** Result stages shown besides award holders (when Settings → Gallery shows finalists). */
    private const FINAL_STAGES = ['finalist', 'honorable_mention', 'winner'];

    /**
     * Gallery entries per cache version and edition. Keyed by version because this service
     * can outlive a flush (Laravel keeps controller instances on their route).
     *
     * @var array<string, Collection<int, Entry>>
     */
    private array $loaded = [];

    public function __construct(
        private readonly GalleryCache $cache,
        private readonly ShowcaseImages $images,
        private readonly GallerySettings $settings,
    ) {
        //
    }

    /**
     * Published editions, newest first.
     *
     * @return Collection<int, Edition>
     */
    public function publishedEditions(): Collection
    {
        return Edition::query()->whereNotNull('results_published_at')->orderByDesc('year')->get();
    }

    public function latest(): ?Edition
    {
        return Edition::query()->whereNotNull('results_published_at')->orderByDesc('year')->first();
    }

    public function edition(int $year): ?Edition
    {
        return Edition::query()->where('year', $year)->whereNotNull('results_published_at')->first();
    }

    public function hasWinners(): bool
    {
        return (bool) $this->cache->remember('has-winners', fn () => Edition::query()->whereNotNull('results_published_at')->exists());
    }

    /**
     * The edition page: overall awards, then each category's winners and finalists.
     *
     * @return array{edition: array<string, mixed>, cover: array<string, mixed>|null, overall: list<array<string, mixed>>, categories: list<array<string, mixed>>}
     */
    public function showcase(Edition $edition): array
    {
        return $this->cache->remember("edition:{$edition->id}:".app()->getLocale(), function () use ($edition) {
            $entries = $this->galleryEntries($edition);
            $cards = $entries->map(fn (Entry $entry) => $this->card($entry, $edition))->toBase();

            $overall = $cards->filter(fn ($card) => $card['award'] !== null && $card['award']['isOverall'])
                ->sortBy(fn ($card) => $card['award']['sort'])->values();

            $categories = $edition->categories()->orderBy('sort_order')->get()
                ->map(function (Category $category) use ($cards, $edition) {
                    $inCategory = $this->sortForCategory($cards->where('category.slug', $category->slug));

                    return [
                        'name' => $category->name,
                        'slug' => $category->slug,
                        'url' => route('winners.category', [$edition->year, $category->slug]),
                        'entries' => $inCategory->take(6)->values()->all(),
                        'count' => $inCategory->count(),
                    ];
                })
                ->filter(fn ($category) => $category['count'] > 0)
                ->values();

            $cover = $overall->first() ?? $cards->first(fn ($card) => $card['award'] !== null) ?? $cards->first();

            return [
                'edition' => $this->summary($edition, $entries),
                'cover' => $cover['photo'] ?? null,
                'overall' => $overall->all(),
                'categories' => $categories->all(),
            ];
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function category(Edition $edition, string $slug): ?array
    {
        $category = $edition->categories()->where('slug', $slug)->first();

        if ($category === null) {
            return null;
        }

        $data = $this->cache->remember("edition:{$edition->id}:category:{$category->id}:".app()->getLocale(), function () use ($edition, $category) {
            $entries = $this->galleryEntries($edition);
            $cards = $this->sortForCategory(
                $entries->where('category_id', $category->id)->map(fn (Entry $entry) => $this->card($entry, $edition))->toBase()
            );

            return [
                'edition' => $this->summary($edition),
                'category' => ['name' => $category->name, 'slug' => $category->slug, 'description' => $category->description, 'isSeries' => $category->type->value === 'series'],
                'entries' => $cards->values()->all(),
                'others' => $edition->categories()->orderBy('sort_order')->get()
                    ->filter(fn (Category $other) => $entries->contains('category_id', $other->id))
                    ->map(fn (Category $other) => ['name' => $other->name, 'slug' => $other->slug, 'url' => route('winners.category', [$edition->year, $other->slug]), 'current' => $other->id === $category->id])
                    ->values()->all(),
            ];
        });

        return $data['entries'] === [] ? null : $data;
    }

    /**
     * One winning or finalist entry with all its images.
     *
     * @return array<string, mixed>|null
     */
    public function entry(Edition $edition, string $code): ?array
    {
        $codes = $this->cache->remember("edition:{$edition->id}:codes", fn () => $this->galleryEntries($edition)->pluck('code')->all());

        if (! in_array($code, $codes, true)) {
            return null;
        }

        return $this->cache->remember("edition:{$edition->id}:entry:{$code}:".app()->getLocale(), function () use ($edition, $code) {
            /** @var Entry $entry */
            $entry = $this->galleryEntries($edition)->firstWhere('code', $code);

            $siblings = $this->sortForCategory(
                $this->galleryEntries($edition)->where('category_id', $entry->category_id)->map(fn (Entry $e) => $this->card($e, $edition))->toBase()
            )->values();
            $index = $siblings->search(fn ($card) => $card['code'] === $code);

            return [
                'edition' => $this->summary($edition),
                'entry' => [
                    ...$this->card($entry, $edition),
                    'statement' => $entry->statement,
                    'awards' => $entry->awards->sortBy(fn (Award $award) => $this->awardSort($award))->map(fn (Award $award) => $this->award($award))->values()->all(),
                    'images' => $entry->images->map(fn (EntryImage $image) => [
                        'photo' => $this->images->photo($image->upload) + ['alt' => $this->alt($entry, $image)],
                        'title' => $image->title,
                        'caption' => $image->caption,
                        'location' => $image->location,
                        'year' => $image->taken_at?->year,
                    ])->values()->all(),
                    'ogImage' => route('og.winner', [$edition->year, $entry->code]),
                ],
                'previous' => $index !== false && $index > 0 ? $siblings[$index - 1] : null,
                'next' => $index !== false && $index < $siblings->count() - 1 ? $siblings[$index + 1] : null,
            ];
        });
    }

    /**
     * Every published edition for the archive page.
     *
     * @return list<array<string, mixed>>
     */
    public function archive(): array
    {
        return $this->cache->remember('archive:'.app()->getLocale(), fn () => $this->publishedEditions()
            ->map(fn (Edition $edition) => $this->showcase($edition))
            ->map(fn (array $showcase) => [...$showcase['edition'], 'cover' => $showcase['cover']])
            ->values()
            ->all());
    }

    /**
     * Award winners of the latest published edition, for the home page.
     *
     * @return array<string, mixed>|null
     */
    public function homeTeaser(int $limit = 6): ?array
    {
        $edition = $this->latest();

        if ($edition === null) {
            return null;
        }

        $showcase = $this->showcase($edition);
        $categoryWinners = collect($showcase['categories'])->map(fn ($category) => $category['entries'][0] ?? null)->filter();
        $entries = collect($showcase['overall'])->concat($categoryWinners)->unique('code')->take($limit)->values();

        return ['edition' => $showcase['edition'], 'entries' => $entries->all()];
    }

    /**
     * Award-winning entries of an edition for the press page, one card per entry with the
     * ids of its images (a series has several).
     *
     * @return list<array<string, mixed>>
     */
    public function pressImages(Edition $edition): array
    {
        return $this->cache->remember("edition:{$edition->id}:press:".app()->getLocale(), fn () => $this->galleryEntries($edition)
            ->filter(fn (Entry $entry) => $entry->awards->isNotEmpty())
            ->sortBy(fn (Entry $entry) => $entry->awards->map(fn (Award $award) => $this->awardSort($award))->min())
            ->map(fn (Entry $entry) => [
                'code' => $entry->code,
                'title' => $this->title($entry),
                'award' => $this->award($entry->awards->sortBy(fn (Award $award) => $this->awardSort($award))->first()),
                'credit' => $this->credit($entry->user),
                'photo' => ($first = $entry->images->first()) ? $this->images->photo($first->upload) + ['alt' => $this->alt($entry, $first)] : null,
                'entryUrl' => route('winners.entry', [$edition->year, $entry->code]),
                'files' => $entry->images->map(fn (EntryImage $image) => ['id' => $image->id, 'position' => $image->position])->values()->all(),
            ])
            ->values()
            ->all());
    }

    /**
     * Whether press may download this image: it belongs to an award of a published edition.
     */
    public function isPressImage(EntryImage $image): bool
    {
        $entry = $image->entry;

        return $entry->status === EntryStatus::Submitted
            && $entry->edition->resultsArePublished()
            && $entry->awards()->exists();
    }

    /**
     * "© Name" when the photographer is public, otherwise the contest.
     */
    public function credit(User $user): string
    {
        $public = $this->photographer($user);

        return $public ? '© '.$public['name'] : __('Courtesy of :site', ['site' => config('app.name')]);
    }

    /**
     * Name, country and short bio — only when the photographer allows it (profile setting).
     *
     * @return array{name: string, country: ?string, bio: ?string}|null
     */
    public function photographer(User $user): ?array
    {
        $profile = $user->profile;

        // Hidden on request, and never for deleted (anonymised) accounts.
        if (($profile !== null && ! $profile->show_in_gallery) || $user->anonymized_at !== null) {
            return null;
        }

        /** @var array<string, string> $countries */
        $countries = config('countries');

        return [
            'name' => $profile?->display_name ?: $user->name,
            'country' => $user->country ? ($countries[$user->country] ?? $user->country) : null,
            'bio' => $profile?->bio ? Str::limit(trim($profile->bio), 280) : null,
        ];
    }

    /**
     * Submitted entries of a published edition that won an award or reached the final.
     *
     * @return Collection<int, Entry>
     */
    public function galleryEntries(Edition $edition): Collection
    {
        if (! $edition->resultsArePublished()) {
            return new Collection;
        }

        return $this->loaded[$this->cache->version().':'.$edition->id] ??= Entry::query()
            ->where('edition_id', $edition->id)
            ->where('status', EntryStatus::Submitted)
            ->where(function (Builder $query) {
                $query->has('awards');

                if ($this->settings->show_finalists) {
                    $query->orWhereHas('result', fn (Builder $result) => $result->whereIn('stage', self::FINAL_STAGES));
                }
            })
            ->with(['category', 'images' => fn ($q) => $q->orderBy('position'), 'images.upload', 'user.profile', 'awards.prize', 'result'])
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Entry $entry, Edition $edition): array
    {
        $first = $entry->images->first();
        $award = $entry->awards->sortBy(fn (Award $award) => $this->awardSort($award))->first();
        $stage = $award->level ?? $entry->result->stage ?? ResultStage::Finalist;

        return [
            'code' => $entry->code,
            'title' => $this->title($entry),
            'url' => route('winners.entry', [$edition->year, $entry->code]),
            'category' => ['name' => $entry->category->name, 'slug' => $entry->category->slug],
            'isSeries' => $entry->isSeries(),
            'imageCount' => $entry->images->count(),
            'stage' => $stage->value,
            'stageLabel' => __($stage->label()),
            'award' => $award ? $this->award($award) : null,
            'rank' => $entry->result->rank ?? 999,
            'photographer' => $this->photographer($entry->user),
            'photo' => $first ? $this->images->photo($first->upload) + ['alt' => $this->alt($entry, $first)] : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function award(?Award $award): ?array
    {
        if ($award === null) {
            return null;
        }

        return [
            'title' => $award->title(),
            'level' => $award->level->value,
            'levelLabel' => __($award->level->label()),
            'citation' => $award->citation ?: null,
            'isOverall' => $award->prize->category_id === null,
            'sort' => $this->awardSort($award),
        ];
    }

    /**
     * Overall prizes first, winners before honorable mentions, then by prize rank.
     */
    private function awardSort(Award $award): int
    {
        return ($award->prize->category_id === null ? 0 : 10_000)
            + ($award->level === ResultStage::Winner ? 0 : 1_000)
            + $award->prize->rank * 10;
    }

    /**
     * Awards first (in award order), then finalists by their final rank.
     *
     * @param  BaseCollection<int, array<string, mixed>>  $cards
     * @return BaseCollection<int, array<string, mixed>>
     */
    private function sortForCategory(BaseCollection $cards): BaseCollection
    {
        return $cards->sortBy([
            fn ($a, $b) => ($a['award']['sort'] ?? 100_000) <=> ($b['award']['sort'] ?? 100_000),
            fn ($a, $b) => $a['rank'] <=> $b['rank'],
        ])->values();
    }

    /**
     * @param  Collection<int, Entry>|null  $entries
     * @return array<string, mixed>
     */
    private function summary(Edition $edition, ?Collection $entries = null): array
    {
        $entries ??= $this->galleryEntries($edition);

        return [
            'name' => $edition->name,
            'year' => $edition->year,
            'url' => route('winners.edition', $edition->year),
            'publishedAt' => $edition->results_published_at?->toIso8601ZuluString(),
            'winnersCount' => $entries->filter(fn (Entry $entry) => $entry->awards->isNotEmpty())->count(),
            'finalistsCount' => $entries->count(),
            'categoriesCount' => $entries->pluck('category_id')->unique()->count(),
            'juryCount' => JuryMember::query()->where('edition_id', $edition->id)->published()->count(),
        ];
    }

    private function title(Entry $entry): string
    {
        return $entry->title ?: ($entry->images->first()->title ?? null) ?: __('Untitled');
    }

    private function alt(Entry $entry, EntryImage $image): string
    {
        return trim(($image->title ?: $this->title($entry)).($image->caption ? ' — '.Str::limit($image->caption, 120) : ''));
    }
}
