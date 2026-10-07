<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Voting\CloseVotingRound;
use App\Actions\Voting\OpenVotingRound;
use App\Actions\Voting\SavePoolSelection;
use App\Actions\Voting\SaveVotingRound;
use App\Enums\VotingPool;
use App\Enums\VotingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VotingRoundRequest;
use App\Models\Edition;
use App\Models\Prize;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Entries\AdminPhotos;
use App\Services\Voting\JudgingGuard;
use App\Services\Voting\PoolCandidates;
use App\Services\Voting\VoteTally;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Results → People's Choice (Phase 22): set up a public vote, pick or snapshot
 * its pool, open it once judging is finalized, close it.
 */
class VotingRoundController extends Controller
{
    public function index(Edition $edition, VoteTally $tally): View
    {
        $rounds = PublicVotingRound::query()->where('edition_id', $edition->id)->with('prize')->withCount('poolEntries')->latest()->get();

        return view('admin::voting.index', [
            'edition' => $edition,
            'rounds' => $rounds,
            'totals' => $rounds->mapWithKeys(fn (PublicVotingRound $round) => [$round->id => $tally->totals($round)]),
        ]);
    }

    public function create(Edition $edition): View
    {
        $round = new PublicVotingRound(['pool' => VotingPool::Finalists]);
        $round->setTranslation('name', (string) config('app.fallback_locale'), "People's Choice {$edition->year}");

        return view('admin::voting.form', $this->formData($edition, $round));
    }

    public function store(VotingRoundRequest $request, Edition $edition, SaveVotingRound $save): RedirectResponse
    {
        $round = $save->handle($edition, null, $request->roundData($edition));

        return redirect()->route('admin.editions.voting.show', [$edition, $round])->with('status', 'Public vote created. Check the pool and open it when judging is finalized.');
    }

    public function show(Request $request, Edition $edition, PublicVotingRound $votingRound, JudgingGuard $guard, PoolCandidates $candidates, VoteTally $tally, AdminPhotos $photos): View
    {
        $round = $votingRound->load('prize');
        $pool = PublicVotingEntry::query()->where('round_id', $round->id)
            ->with(['category', 'entry.user:id,name', 'entry.images' => fn ($q) => $q->with('upload')->limit(1)])
            ->get()->sortBy(fn (PublicVotingEntry $p) => [$p->category->sort_order, $p->entry->code])->values();
        $manual = $round->pool === VotingPool::Manual && $round->isEditable();
        $viewer = $request->user();
        $choices = $manual ? $candidates->forManualSelection($round) : collect();

        return view('admin::voting.show', [
            'edition' => $edition,
            'round' => $round,
            'pool' => $pool,
            'photos' => $pool->mapWithKeys(fn (PublicVotingEntry $p) => [$p->id => $photos->for($viewer, $p->entry->images->first()?->upload)]),
            'judging' => $guard->relevantRounds($round, $manual ? $choices->pluck('category_id')->unique()->values() : null),
            'blockers' => $round->isEditable() ? $guard->blockers($round) : [],
            'candidates' => $choices,
            'candidatePhotos' => $choices->mapWithKeys(fn ($entry) => [$entry->id => $photos->for($viewer, $entry->images->first()?->upload)]),
            'selected' => $pool->pluck('entry_id')->all(),
            'totals' => $tally->totals($round),
        ]);
    }

    public function edit(Edition $edition, PublicVotingRound $votingRound): View
    {
        return view('admin::voting.form', $this->formData($edition, $votingRound));
    }

    public function update(VotingRoundRequest $request, Edition $edition, PublicVotingRound $votingRound, SaveVotingRound $save): RedirectResponse
    {
        $save->handle($edition, $votingRound, $request->roundData($edition));

        return redirect()->route('admin.editions.voting.show', [$edition, $votingRound])->with('status', 'Public vote saved.');
    }

    public function destroy(Edition $edition, PublicVotingRound $votingRound): RedirectResponse
    {
        if (! $votingRound->isEditable()) {
            throw ValidationException::withMessages(['round' => 'An opened vote cannot be deleted; its votes are part of the record.']);
        }

        $votingRound->delete();

        return redirect()->route('admin.editions.voting.index', $edition)->with('status', 'Draft vote deleted.');
    }

    public function open(Request $request, Edition $edition, PublicVotingRound $votingRound, OpenVotingRound $open): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $open->handle($votingRound, $user);

        return back()->with('status', $votingRound->opens_at?->isFuture()
            ? 'The vote is scheduled. It appears on the site, and the photographers are emailed, when it opens.'
            : 'The vote is open. The photographers in the pool are being emailed their links.');
    }

    public function close(Request $request, Edition $edition, PublicVotingRound $votingRound, CloseVotingRound $close): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $close->handle($votingRound, $user);

        return back()->with('status', 'The vote is closed. Review flagged votes, then give the prize from the ranking.');
    }

    public function pool(Request $request, Edition $edition, PublicVotingRound $votingRound, SavePoolSelection $save): RedirectResponse
    {
        $data = $request->validate(['entries' => ['array'], 'entries.*' => ['integer']]);
        /** @var User $user */
        $user = $request->user();
        $count = $save->handle($votingRound, array_map('intval', (array) ($data['entries'] ?? [])), $user);

        return back()->with('status', "Pool saved: {$count} ".str('entry')->plural($count).'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Edition $edition, PublicVotingRound $round): array
    {
        return [
            'edition' => $edition,
            'round' => $round,
            'pools' => VotingPool::cases(),
            'prizes' => Prize::query()->where('edition_id', $edition->id)->with('category')
                ->orderByRaw('category_id is not null')->orderBy('category_id')->orderBy('rank')->get(),
            'locales' => config('contest.locales'),
            'live' => $round->exists && $round->status !== VotingStatus::Draft,
        ];
    }
}
