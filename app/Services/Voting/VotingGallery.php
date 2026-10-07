<?php

namespace App\Services\Voting;

use App\Enums\EntryStatus;
use App\Models\Award;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Services\Gallery\GalleryCache;
use App\Services\Gallery\ShowcaseImages;
use App\Services\Gallery\WinnersGallery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Data for the public People's Choice pages (Phase 22). Only public rounds (opened and
 * started) are shown; pool entries appear in a stable shuffled order, so no entry gets
 * the top spot for its code or category; photographers stay anonymous until the
 * results are out unless the round names them. Cards are cached; vote counts are not.
 *
 * @phpstan-type VoteCard array{code: string, title: string, url: string, category: array{name: string, slug: string}, isSeries: bool, imageCount: int, photographer: array{name: string, country: string|null, bio: string|null}|null, photo: array{alt: string, src: string, srcset: string, width: int, height: int}|null}
 */
class VotingGallery
{
    public const NAV_CACHE_KEY = 'voting:nav';

    public function __construct(
        private readonly GalleryCache $cache,
        private readonly ShowcaseImages $images,
        private readonly WinnersGallery $winners,
    ) {
        //
    }

    /**
     * The round /vote shows: one taking votes, else the most recent public one.
     */
    public function current(): ?PublicVotingRound
    {
        $rounds = PublicVotingRound::query()->public()->with('edition')->orderByDesc('opens_at')->limit(10)->get();

        return $rounds->first(fn (PublicVotingRound $round) => $round->isAcceptingVotes()) ?? $rounds->first();
    }

    /**
     * The menu link while a vote is open (shared with every page, cached briefly).
     *
     * @return array{name: string, url: string, closesAt: string|null}|null
     */
    public function navLink(): ?array
    {
        $round = Cache::remember(self::NAV_CACHE_KEY.':'.app()->getLocale(), 60, function () {
            $round = $this->current();

            return $round?->isAcceptingVotes() ? [
                'name' => $round->title(),
                'url' => route('voting.round', $round),
                'closesAt' => $round->closes_at?->toIso8601String(),
            ] : false;
        });

        return $round ?: null;
    }

    /**
     * Drops the cached menu link (every locale) after a round opens, closes or changes.
     */
    public static function forgetNav(): void
    {
        foreach (array_keys((array) config('contest.locales')) as $locale) {
            Cache::forget(self::NAV_CACHE_KEY.':'.$locale);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function round(PublicVotingRound $round): array
    {
        $cards = $this->cards($round);
        $counts = $round->show_live_counts ? $this->counts($round) : null;
        $categories = $cards->groupBy(fn (array $card): string => $card['category']['slug'])
            ->map(fn (Collection $group) => [
                'name' => $group->first()['category']['name'],
                'slug' => $group->first()['category']['slug'],
                'entries' => $group->map(fn (array $card) => $this->withVotes($card, $counts))->values()->all(),
            ])->values()->all();

        return [
            'round' => $this->summary($round, $counts),
            'categories' => $categories,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function entry(PublicVotingRound $round, string $code): ?array
    {
        $cards = $this->cards($round);
        $card = $cards->firstWhere('code', $code);

        if ($card === null) {
            return null;
        }

        $counts = $round->show_live_counts ? $this->counts($round) : null;
        $siblings = $cards->where('category.slug', $card['category']['slug'])->values();
        $index = (int) $siblings->search(fn (array $c) => $c['code'] === $code);

        $details = $this->cache->remember("voting:{$round->id}:entry:{$code}:".app()->getLocale(), function () use ($round, $code) {
            $entry = $this->poolQuery($round)->whereHas('entry', fn ($q) => $q->where('code', $code))->first()?->entry;

            return [
                'statement' => $entry?->statement,
                'images' => $entry?->images->map(fn (EntryImage $image) => [
                    'photo' => $this->images->photo($image->upload) + ['alt' => $this->alt($entry, $image)],
                    'title' => $image->title,
                    'caption' => $image->caption,
                    'location' => $image->location,
                    'year' => $image->taken_at?->year,
                ])->values()->all() ?? [],
            ];
        });

        return [
            'round' => $this->summary($round, $counts),
            'entry' => [...$this->withVotes($card, $counts), ...$details],
            'previous' => $index > 0 ? $siblings[$index - 1] : null,
            'next' => $index < $siblings->count() - 1 ? $siblings[$index + 1] : null,
        ];
    }

    /**
     * A pool entry's card by code (for the confirmation page).
     *
     * @return array<string, mixed>|null
     */
    public function card(PublicVotingRound $round, string $code): ?array
    {
        return $this->cards($round)->firstWhere('code', $code);
    }

    /**
     * @param  array<string, int>|null  $counts
     * @return array<string, mixed>
     */
    private function summary(PublicVotingRound $round, ?array $counts): array
    {
        $edition = $round->edition;

        return [
            'name' => $round->title(),
            'slug' => $round->slug,
            'description' => $round->getTranslation('description', app()->getLocale()) ?: null,
            'url' => route('voting.round', $round),
            'edition' => ['name' => $edition->name, 'year' => $edition->year, 'timezone' => $edition->timezone],
            'accepting' => $round->isAcceptingVotes(),
            'ended' => $round->hasEnded(),
            'closesAt' => $round->closes_at?->toIso8601String(),
            'votesPerVoter' => $round->votes_per_voter,
            'showCounts' => $round->show_live_counts,
            'totalVotes' => $counts !== null ? array_sum($counts) : null,
            'winner' => $this->winner($round, $counts),
        ];
    }

    /**
     * The People's Choice winner, once awarded and the edition's results are out (embargo).
     *
     * @param  array<string, int>|null  $counts
     * @return array<string, mixed>|null
     */
    private function winner(PublicVotingRound $round, ?array $counts): ?array
    {
        if ($round->prize_id === null || ! $round->hasEnded() || ! $round->edition->resultsArePublished()) {
            return null;
        }

        $award = Award::query()->where('prize_id', $round->prize_id)->with(['entry:id,code', 'prize'])->first();
        $card = $award ? $this->card($round, $award->entry->code) : null;

        return $card ? [...$this->withVotes($card, $counts), 'prize' => $award->title()] : null;
    }

    /**
     * Every pool entry still in the running, as cards in the round's shuffled order.
     *
     * @return Collection<int, VoteCard>
     */
    private function cards(PublicVotingRound $round): Collection
    {
        $named = $round->showsPhotographers();

        return collect($this->cache->remember("voting:{$round->id}:cards:".app()->getLocale().':'.(int) $named, fn () => $this->poolQuery($round)->get()
            ->sortBy(fn (PublicVotingEntry $p) => [$p->category->sort_order, $p->category_id, crc32($round->id.':'.$p->entry->code)])
            ->map(function (PublicVotingEntry $p) use ($round, $named) {
                $entry = $p->entry;
                $first = $entry->images->first();

                return [
                    'code' => $entry->code,
                    'title' => $this->title($entry),
                    'url' => route('voting.entry', [$round, $entry->code]),
                    'category' => ['name' => (string) $p->category->name, 'slug' => $p->category->slug],
                    'isSeries' => $entry->isSeries(),
                    'imageCount' => $entry->images->count(),
                    'photographer' => $named ? $this->winners->photographer($entry->user) : null,
                    'photo' => $first ? $this->images->photo($first->upload) + ['alt' => $this->alt($entry, $first)] : null,
                ];
            })->values()->all()));
    }

    /**
     * @return Builder<PublicVotingEntry>
     */
    private function poolQuery(PublicVotingRound $round): Builder
    {
        return PublicVotingEntry::query()->where('round_id', $round->id)
            ->whereHas('entry', fn ($q) => $q->where('status', EntryStatus::Submitted))
            ->with(['category', 'entry.user.profile', 'entry.images.upload']);
    }

    /**
     * @return array<string, int> entry code => counted votes
     */
    private function counts(PublicVotingRound $round): array
    {
        return PublicVotingEntry::query()->where('round_id', $round->id)
            ->join('entries', 'entries.id', '=', 'public_voting_entries.entry_id')
            ->pluck('public_voting_entries.votes_count', 'entries.code')
            ->map(fn ($count) => (int) $count)->all();
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, int>|null  $counts
     * @return array<string, mixed>
     */
    private function withVotes(array $card, ?array $counts): array
    {
        return [...$card, 'votes' => $counts !== null ? ($counts[$card['code']] ?? 0) : null];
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
