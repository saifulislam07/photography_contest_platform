<?php

namespace App\Http\Controllers\Site;

use App\Actions\Voting\ConfirmVote;
use App\Actions\Voting\RequestVote;
use App\Enums\VoteOutcome;
use App\Http\Controllers\Controller;
use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use App\Services\Voting\VotingGallery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The People's Choice pages (Phase 22): the pool of a public round, an entry with its
 * vote form (email + Turnstile, throttled per IP in routes/web.php) and the page the
 * emailed confirmation link opens. Draft and not-yet-started rounds are a 404.
 */
class VotingController extends Controller
{
    private const VOTED_SESSION_KEY = 'voting_voted';

    public function __construct(private readonly VotingGallery $gallery)
    {
        //
    }

    /**
     * /vote: the vote that is running (or the latest one), else a "no vote right now" page.
     */
    public function current(): Response|RedirectResponse
    {
        $round = $this->gallery->current();

        if ($round !== null) {
            return redirect()->route('voting.round', $round);
        }

        seo()->title(__('People\'s Choice'))->description(__('Vote for your favourite photographs when the public vote is open.'));

        return Inertia::render('Public/Voting/Round', ['round' => null, 'categories' => [], 'voted' => []]);
    }

    public function round(Request $request, PublicVotingRound $round): Response
    {
        abort_unless($round->isPublic(), 404);

        $data = $this->gallery->round($round);
        $cover = $data['categories'][0]['entries'][0]['photo'] ?? null;

        seo()->title($round->title())
            ->description(__('Vote for your favourite photograph in :round. Every vote is confirmed by email.', ['round' => $round->title()]))
            ->image($cover['src'] ?? null);

        return Inertia::render('Public/Voting/Round', [...$data, 'voted' => $this->voted($request, $round)])
            ->withViewData(['preloadImage' => $cover]);
    }

    public function entry(Request $request, PublicVotingRound $round, string $code): Response
    {
        abort_unless($round->isPublic(), 404);
        $data = $this->gallery->entry($round, $code) ?? abort(404);

        seo()->title($data['entry']['title'].' — '.$round->title())
            ->description(__('Vote for “:title” in :round.', ['title' => $data['entry']['title'], 'round' => $round->title()]))
            ->image($data['entry']['photo']['src'] ?? null);

        return Inertia::render('Public/Voting/Entry', [...$data, 'voted' => in_array($code, $this->voted($request, $round), true)])
            ->withViewData(['preloadImage' => $data['entry']['images'][0]['photo'] ?? null]);
    }

    public function vote(Request $request, PublicVotingRound $round, string $code, RequestVote $requestVote): RedirectResponse
    {
        abort_unless($round->isPublic(), 404);

        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:190']]);

        $requestVote->handle($round, $code, (string) $data['email'], (string) $request->ip(), $request->userAgent());

        return back()->with('status', __('Check your inbox: we sent you a link to confirm your vote. It counts once you confirm it.'));
    }

    /**
     * The page the emailed link opens. Confirming is a button (POST), so link scanners
     * that open every URL in an email cannot confirm a vote on their own.
     */
    public function confirmPage(Request $request, string $token): Response
    {
        seo()->title(__('Confirm your vote'))->noindex();
        $vote = PublicVote::findByToken($token);
        $outcome = VoteOutcome::tryFrom((string) $request->session()->get('voteOutcome'));

        if ($vote === null) {
            return $this->confirmation(VoteOutcome::Invalid, $token);
        }

        $round = $vote->round;
        $state = $outcome ?? match (true) {
            $vote->confirmed_at !== null => VoteOutcome::AlreadyConfirmed,
            ! $round->isAcceptingVotes() => VoteOutcome::Closed,
            $vote->token_expires_at === null || $vote->token_expires_at->isPast() => VoteOutcome::Expired,
            default => null, // ready to confirm
        };

        return $this->confirmation($state, $token, $round, $vote);
    }

    public function confirm(Request $request, string $token, ConfirmVote $confirm): RedirectResponse
    {
        $result = $confirm->handle($token, (string) $request->ip());

        if ($result->outcome->counts() && $result->vote !== null) {
            $code = (string) $result->vote->entry()->value('code');
            $request->session()->put(self::VOTED_SESSION_KEY.'.'.$result->vote->round_id, array_values(array_unique([...$this->voted($request, $result->vote->round), $code])));
        }

        return redirect()->route('voting.confirm', $token)->with('voteOutcome', $result->outcome->value);
    }

    private function confirmation(?VoteOutcome $state, string $token, ?PublicVotingRound $round = null, ?PublicVote $vote = null): Response
    {
        $card = $round && $vote ? $this->gallery->card($round, (string) $vote->entry()->value('code')) : null;

        return Inertia::render('Public/Voting/Confirm', [
            'state' => $state === null ? 'ready' : $state->value,
            'counts' => $state !== null && $state->counts(),
            'message' => $state ? __($state->message()) : null,
            'token' => $token,
            'entry' => $card,
            'round' => $round ? ['name' => $round->title(), 'url' => route('voting.round', $round), 'public' => $round->isPublic()] : null,
        ]);
    }

    /**
     * Entry codes this browser confirmed a vote for (shown as "Your vote" on the cards).
     *
     * @return list<string>
     */
    private function voted(Request $request, PublicVotingRound $round): array
    {
        return array_values((array) $request->session()->get(self::VOTED_SESSION_KEY.'.'.$round->id, []));
    }
}
