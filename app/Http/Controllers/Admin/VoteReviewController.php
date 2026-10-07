<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Voting\AwardPeoplesChoice;
use App\Actions\Voting\MarkVotesReviewed;
use App\Actions\Voting\RestoreVotes;
use App\Actions\Voting\VoidVotes;
use App\Enums\VoteFlag;
use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Entries\AdminPhotos;
use App\Services\Voting\VoteScanner;
use App\Services\Voting\VoteTally;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * People's Choice results and fraud review (Phase 22): the ranking (and the prize from it),
 * the flagged votes grouped by cluster, and voiding / restoring / keeping votes with a reason.
 */
class VoteReviewController extends Controller
{
    private const STATUSES = ['flagged' => 'Waiting for review', 'kept' => 'Kept after review', 'voided' => 'Voided', 'all' => 'All confirmed'];

    public function ranking(Request $request, Edition $edition, PublicVotingRound $votingRound, VoteTally $tally, AdminPhotos $photos): View
    {
        $round = $votingRound->load('prize.category');
        $ranking = $tally->ranking($round);
        $overall = $tally->overall($round);
        $viewer = $request->user();
        $award = $round->prize_id ? Award::query()->where('prize_id', $round->prize_id)->with('entry:id,code,title')->first() : null;
        $leaders = $round->prize ? $tally->leaders($round, $round->prize->category_id) : [];

        $thumbs = collect($overall)->mapWithKeys(fn (array $row) => [
            $row['poolEntry']->entry_id => $photos->for($viewer, $row['poolEntry']->entry->images->first()?->upload),
        ]);

        return view('admin::voting.ranking', [
            'edition' => $edition,
            'round' => $round,
            'ranking' => $ranking,
            'overall' => array_slice($overall, 0, 10),
            'photos' => $thumbs,
            'award' => $award,
            'leaders' => array_values(array_filter($overall, fn (array $row) => in_array($row['poolEntry']->entry_id, $leaders, true))),
            'totals' => $tally->totals($round),
            'locales' => config('contest.locales'),
        ]);
    }

    public function review(Request $request, Edition $edition, PublicVotingRound $votingRound, VoteTally $tally): View
    {
        $round = $votingRound;
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'flagged';
        $flag = VoteFlag::tryFrom((string) $request->query('flag'));
        $ip = $request->filled('ip') ? (string) $request->query('ip') : null;
        $subnet = $request->filled('subnet') ? (string) $request->query('subnet') : null;

        $votes = PublicVote::query()->where('round_id', $round->id)->whereNotNull('confirmed_at')
            ->when($status === 'flagged', fn (Builder $q) => $q->awaitingReview())
            ->when($status === 'kept', fn (Builder $q) => $q->whereNotNull('flagged_at')->whereNotNull('reviewed_at')->whereNull('voided_at'))
            ->when($status === 'voided', fn (Builder $q) => $q->whereNotNull('voided_at'))
            ->when($flag, fn (Builder $q, VoteFlag $f) => $q->whereJsonContains('flags', $f->value))
            ->when($ip, fn (Builder $q, string $hash) => $q->where(fn (Builder $q) => $q->where('ip_hash', $hash)->orWhere('confirm_ip_hash', $hash)))
            ->when($subnet, fn (Builder $q, string $hash) => $q->where('subnet_hash', $hash))
            ->with(['entry:id,code,title', 'category:id,name', 'voider:id,name'])
            ->orderByDesc('confirmed_at')->paginate(50)->withQueryString();

        return view('admin::voting.review', [
            'edition' => $edition,
            'round' => $round,
            'votes' => $votes,
            'status' => $status,
            'statuses' => self::STATUSES,
            'flag' => $flag,
            'filters' => array_filter(['ip' => $ip, 'subnet' => $subnet]),
            'flagCounts' => $this->flagCounts($round),
            'clusters' => $this->clusters($round),
            'totals' => $tally->totals($round),
        ]);
    }

    public function void(Request $request, Edition $edition, PublicVotingRound $votingRound, VoidVotes $void): RedirectResponse
    {
        $data = $this->validateSelection($request, true);
        /** @var User $user */
        $user = $request->user();
        $count = $void->handle($votingRound, $data['votes'], (string) $data['reason'], $user);

        return back()->with('status', "{$count} ".str('vote')->plural($count).' voided. The ranking is recounted.');
    }

    public function restore(Request $request, Edition $edition, PublicVotingRound $votingRound, RestoreVotes $restore): RedirectResponse
    {
        $data = $this->validateSelection($request, true);
        /** @var User $user */
        $user = $request->user();
        $count = $restore->handle($votingRound, $data['votes'], (string) $data['reason'], $user);

        return back()->with('status', "{$count} ".str('vote')->plural($count).' restored. The ranking is recounted.');
    }

    public function keep(Request $request, Edition $edition, PublicVotingRound $votingRound, MarkVotesReviewed $mark): RedirectResponse
    {
        $data = $this->validateSelection($request, false);
        /** @var User $user */
        $user = $request->user();
        $count = $mark->handle($votingRound, $data['votes'], $user);

        return back()->with('status', "{$count} ".str('vote')->plural($count).' kept; they go on counting.');
    }

    public function scan(Edition $edition, PublicVotingRound $votingRound, VoteScanner $scanner): RedirectResponse
    {
        $waiting = $scanner->scan($votingRound);

        return back()->with('status', "Scan finished: {$waiting} ".str('vote')->plural($waiting).' waiting for review.');
    }

    public function award(Request $request, Edition $edition, PublicVotingRound $votingRound, AwardPeoplesChoice $award): RedirectResponse
    {
        Gate::authorize('results.manage');

        $data = $request->validate([
            'entry_id' => ['required', 'integer', Rule::exists('public_voting_entries', 'entry_id')->where('round_id', $votingRound->id)],
            'citation' => ['nullable', 'array'],
            'citation.*' => ['nullable', 'string', 'max:2000'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $entry = Entry::query()->findOrFail((int) $data['entry_id']);
        $given = $award->handle($votingRound->load('prize'), $entry, $user, (array) ($data['citation'] ?? []));

        return back()->with('status', "{$given->title()}: awarded to {$entry->code}.");
    }

    /**
     * @return array{votes: list<int>, reason?: string}
     */
    private function validateSelection(Request $request, bool $needsReason): array
    {
        $data = $request->validate([
            'votes' => ['required', 'array', 'min:1', 'max:5000'],
            'votes.*' => ['integer'],
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'max:500'],
        ], ['votes.required' => 'Select at least one vote.']);

        return ['votes' => array_values(array_map('intval', $data['votes'])), 'reason' => (string) ($data['reason'] ?? '')];
    }

    /**
     * @return array<string, int> flag => votes waiting for review with it
     */
    private function flagCounts(PublicVotingRound $round): array
    {
        $counts = [];

        foreach (VoteFlag::cases() as $flag) {
            $counts[$flag->value] = PublicVote::query()->where('round_id', $round->id)->awaitingReview()->whereJsonContains('flags', $flag->value)->count();
        }

        return $counts;
    }

    /**
     * The largest groups among flagged, still counting votes: per IP address, per network, per entry burst.
     *
     * @return array<string, list<object>>
     */
    private function clusters(PublicVotingRound $round): array
    {
        $base = fn (VoteFlag $flag) => PublicVote::query()->where('public_votes.round_id', $round->id)->whereNotNull('public_votes.confirmed_at')
            ->whereNull('public_votes.voided_at')->whereNull('public_votes.reviewed_at')->whereJsonContains('public_votes.flags', $flag->value)->toBase();
        $summary = 'count(*) as votes, count(distinct email_hash) as voters, count(distinct entry_id) as entries, min(confirmed_at) as first_at, max(confirmed_at) as last_at';

        return [
            'ip' => $base(VoteFlag::SameIp)->selectRaw("ip_hash as hash, {$summary}")->groupBy('ip_hash')->orderByDesc('votes')->limit(8)->get()->all(),
            'subnet' => $base(VoteFlag::SameSubnet)->selectRaw("subnet_hash as hash, {$summary}")->groupBy('subnet_hash')->orderByDesc('votes')->limit(8)->get()->all(),
            'burst' => $base(VoteFlag::Burst)->join('entries', 'entries.id', '=', 'public_votes.entry_id')
                ->selectRaw('entries.code as code, entries.title as title, count(*) as votes, min(public_votes.confirmed_at) as first_at, max(public_votes.confirmed_at) as last_at')
                ->groupBy('entries.code', 'entries.title')->orderByDesc('votes')->limit(8)->get()->all(),
        ];
    }
}
