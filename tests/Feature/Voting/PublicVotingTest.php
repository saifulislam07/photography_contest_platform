<?php

require_once __DIR__.'/VotingSupport.php';
require_once __DIR__.'/../Operations/OperationsTestSupport.php';

use App\Actions\Results\AssignAward;
use App\Actions\Results\ComputeResults;
use App\Actions\Voting\AwardPeoplesChoice;
use App\Actions\Voting\CloseVotingRound;
use App\Actions\Voting\ConfirmVote;
use App\Actions\Voting\OpenVotingRound;
use App\Actions\Voting\RequestVote;
use App\Enums\EntryStatus;
use App\Enums\ResultStage;
use App\Enums\Role;
use App\Enums\RoundStatus;
use App\Enums\VoteFlag;
use App\Enums\VoteOutcome;
use App\Enums\VotingPool;
use App\Enums\VotingStatus;
use App\Jobs\NotifyVotingEntrants;
use App\Mail\TemplateMail;
use App\Models\Award;
use App\Models\Entry;
use App\Models\JudgingRound;
use App\Models\Prize;
use App\Models\PrizePayout;
use App\Models\PublicVote;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Results\ResultsChecklist;
use App\Services\Uploads\FakeMultipartStorage;
use App\Services\Uploads\MultipartStorage;
use App\Services\Voting\VoterFingerprint;
use App\Services\Voting\VoteScanner;
use App\Services\Voting\VoteTally;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
 * Phase 22: People's Choice public voting.
 */

beforeEach(function () {
    fakeGalleryDisks();
    Mail::fake();
});

function votingAdmin(): User
{
    return opsStaff(Role::SuperAdmin);
}

function openRound(PublicVotingRound $round): PublicVotingRound
{
    return app(OpenVotingRound::class)->handle($round, votingAdmin());
}

/**
 * Requests and confirms a vote through the actions (no HTTP throttle); returns the outcome.
 */
function castVote(PublicVotingRound $round, Entry $entry, string $email, string $ip = '203.0.113.5', ?string $agent = 'Mozilla/5.0 (Test)'): VoteOutcome
{
    app(RequestVote::class)->handle($round->fresh(), $entry->code, $email, $ip, $agent);

    return app(ConfirmVote::class)->handle(voteToken($email), $ip)->outcome;
}

function votesFor(PublicVotingRound $round, Entry $entry): int
{
    return (int) PublicVotingEntry::query()->where('round_id', $round->id)->where('entry_id', $entry->id)->value('votes_count');
}

describe('opening a vote', function () {
    it('cannot open before the judging of its entries is finalized', function () {
        $v = votingEdition(judging: RoundStatus::Closed);
        $round = votingRound($v['edition']);

        expect(fn () => openRound($round))->toThrow(ValidationException::class);
        expect($round->fresh()->status)->toBe(VotingStatus::Draft)
            ->and(PublicVotingEntry::query()->count())->toBe(0);

        // Through the admin: refused with the unfinished rounds named.
        $this->actingAs(votingAdmin())->post(route('admin.editions.voting.open', [$v['edition'], $round]))
            ->assertSessionHasErrors('open');
        $this->get(route('admin.editions.voting.show', [$v['edition'], $round]))->assertOk()
            ->assertSee('Cannot open yet')->assertSee('Street — shortlist (Street) is still closed.', false);

        // Not public while a draft.
        auth()->logout();
        $this->get(route('voting.round', $round))->assertNotFound();

        // A judging round with no entries judged yet also blocks it.
        $v['rounds'][0]->forceFill(['status' => RoundStatus::Finalized])->save();
        $v['rounds'][1]->forceFill(['status' => RoundStatus::Finalized])->save();
        $later = new JudgingRound(['name' => 'Street — final', 'category_id' => $v['street']->id, 'stage' => 'final', 'method' => 'score', 'advance_rule' => 'manual']);
        $later->edition_id = $v['edition']->id;
        $later->sequence = 2;
        $later->save();

        expect(fn () => openRound($round))->toThrow(ValidationException::class);

        $later->forceFill(['status' => RoundStatus::Finalized])->save();
        openRound($round);

        expect($round->fresh()->status)->toBe(VotingStatus::Open)
            ->and(Activity::query()->where('log_name', 'voting')->where('event', 'voting_opened')->exists())->toBeTrue();
    });

    it('takes the finalists, or the whole shortlist, as its pool when it opens', function () {
        $v = votingEdition();

        $finalists = openRound(votingRound($v['edition']));
        expect($finalists->poolEntries()->pluck('entry_id')->sort()->values()->all())
            ->toBe(collect([$v['a'], $v['b'], $v['c'], $v['f'], $v['g']])->pluck('id')->sort()->values()->all());

        $shortlist = openRound(votingRound($v['edition'], VotingPool::Shortlisted));
        expect($shortlist->poolEntries()->pluck('entry_id')->all())->toContain($v['d']->id)->not->toContain($v['e']->id)
            ->and($shortlist->poolEntries()->count())->toBe(6);
    });

    it('only checks the judging of the categories in a hand-picked pool', function () {
        $v = votingEdition();
        app(ComputeResults::class)->handle($v['edition']);
        $v['rounds'][0]->forceFill(['status' => RoundStatus::Closed])->save(); // Street still being judged
        $round = votingRound($v['edition'], VotingPool::Manual);

        $this->actingAs(votingAdmin())->put(route('admin.editions.voting.pool', [$v['edition'], $round]), ['entries' => [$v['f']->id, $v['g']->id, $v['e']->id]])
            ->assertSessionHasNoErrors();
        // The not-selected entry is no candidate.
        expect($round->poolEntries()->pluck('entry_id')->sort()->values()->all())->toBe([$v['f']->id, $v['g']->id]);

        openRound($round);
        expect($round->fresh()->status)->toBe(VotingStatus::Open);

        $streetPool = votingRound($v['edition'], VotingPool::Manual);
        $this->put(route('admin.editions.voting.pool', [$v['edition'], $streetPool]), ['entries' => [$v['a']->id]]);
        expect(fn () => openRound($streetPool))->toThrow(ValidationException::class);
    });

    it('emails every photographer in the pool once, with the link to share', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        $mails = Mail::queued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'voting.entry_in_pool');
        expect($mails)->toHaveCount(5);

        $toA = $mails->first(fn (TemplateMail $mail) => $mail->hasTo($v['a']->user->email));
        expect($toA->data['vote_url'])->toBe(route('voting.entry', [$round, $v['a']->code]))
            ->and($round->fresh()->entrants_notified_at)->not->toBeNull();

        // Running again sends nothing new.
        dispatch_sync(new NotifyVotingEntrants($round));
        expect(Mail::queued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'voting.entry_in_pool'))->toHaveCount(5);
    });

    it('waits for a later opening date before showing the vote or emailing anyone', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition'], attributes: ['opens_at' => now()->addDay()]));

        $this->get(route('voting.round', $round))->assertNotFound();
        expect(Mail::queued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'voting.entry_in_pool'))->toHaveCount(0);

        $this->travel(25)->hours();
        $this->artisan('voting:sync')->assertSuccessful();

        $this->get(route('voting.round', $round))->assertOk();
        expect(Mail::queued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'voting.entry_in_pool'))->toHaveCount(5);
    });
});

describe('voting', function () {
    it('counts a vote only once it is confirmed from the emailed link', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition'], attributes: ['show_live_counts' => true]));

        $this->post(route('voting.vote', [$round, $v['a']->code]), ['email' => 'Maya@Example.org'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $vote = PublicVote::query()->sole();
        expect($vote->confirmed_at)->toBeNull()
            ->and(votesFor($round, $v['a']))->toBe(0)
            ->and(app(VoteTally::class)->totals($round))->toMatchArray(['counted' => 0, 'pending' => 1]);

        $this->get(route('voting.entry', [$round, $v['a']->code]))->assertInertia(fn (Assert $page) => $page
            ->component('Public/Voting/Entry')->where('entry.votes', 0)->where('voted', false));

        // The link opens a page with a button: opening it alone (mail scanners) confirms nothing.
        $token = voteToken('Maya@Example.org');
        $this->get(route('voting.confirm', $token))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Voting/Confirm')->where('state', 'ready')->where('entry.code', $v['a']->code));
        expect($vote->fresh()->confirmed_at)->toBeNull();

        $this->post(route('voting.confirm.store', $token))->assertRedirect(route('voting.confirm', $token));
        $this->get(route('voting.confirm', $token))->assertInertia(fn (Assert $page) => $page->where('state', 'confirmed')->where('counts', true));

        expect($vote->fresh()->confirmed_at)->not->toBeNull()
            ->and(votesFor($round, $v['a']))->toBe(1);

        $this->get(route('voting.entry', [$round, $v['a']->code]))->assertInertia(fn (Assert $page) => $page
            ->where('entry.votes', 1)->where('voted', true));
        $this->get(route('voting.round', $round))->assertInertia(fn (Assert $page) => $page->where('round.totalVotes', 1)->where('voted', [$v['a']->code]));

        // A second confirmation changes nothing.
        $this->post(route('voting.confirm.store', $token));
        expect(votesFor($round, $v['a']))->toBe(1);
    });

    it('allows one vote per email and category, whatever the spelling of the address', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        expect(castVote($round, $v['a'], 'jane.doe@gmail.com'))->toBe(VoteOutcome::Confirmed)
            // Another Street entry, same mailbox written differently: not counted.
            ->and(castVote($round, $v['b'], 'JaneDoe+contest@googlemail.com'))->toBe(VoteOutcome::CategoryFull)
            // Another category: counted.
            ->and(castVote($round, $v['f'], 'janedoe@gmail.com'))->toBe(VoteOutcome::Confirmed);

        expect(votesFor($round, $v['a']))->toBe(1)
            ->and(votesFor($round, $v['b']))->toBe(0)
            ->and(votesFor($round, $v['f']))->toBe(1);

        // Asking again for the same entry sends no new link once counted.
        Mail::fake();
        app(RequestVote::class)->handle($round, $v['a']->code, 'jane.doe@gmail.com', '203.0.113.5', 'Mozilla/5.0');
        Mail::assertNothingQueued();
        expect(PublicVote::query()->where('entry_id', $v['a']->id)->count())->toBe(1);
    });

    it('allows several votes per category when the round says so', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition'], attributes: ['votes_per_voter' => 2]));

        expect(castVote($round, $v['a'], 'sam@example.org'))->toBe(VoteOutcome::Confirmed)
            ->and(castVote($round, $v['b'], 'sam@example.org'))->toBe(VoteOutcome::Confirmed)
            ->and(castVote($round, $v['c'], 'sam@example.org'))->toBe(VoteOutcome::CategoryFull);

        expect(PublicVote::query()->counted()->pluck('slot')->sort()->values()->all())->toBe([1, 2]);
    });

    it('enforces the limit at the database when two links are confirmed at once', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));
        $vote = fn (Entry $entry) => PublicVote::query()->forceCreate([
            'round_id' => $round->id, 'entry_id' => $entry->id, 'category_id' => $entry->category_id, 'email_hash' => str_repeat('a', 64),
            'email_domain' => 'example.org', 'ip_hash' => str_repeat('b', 64), 'subnet_hash' => str_repeat('c', 64), 'confirmed_at' => now(), 'slot' => 1,
        ]);

        $vote($v['a']);
        expect(fn () => $vote($v['b']))->toThrow(UniqueConstraintViolationException::class);
    });

    it('blocks throwaway mailboxes', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        foreach (['someone@mailinator.com', 'someone@eu.mailinator.com', 'x@YOPMAIL.com'] as $email) {
            $this->post(route('voting.vote', [$round, $v['a']->code]), ['email' => $email])->assertSessionHasErrors('email');
        }

        expect(PublicVote::query()->count())->toBe(0);
        Mail::assertNotQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'voting.confirm_vote');
    });

    it('limits vote requests per IP address', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        foreach (range(1, 5) as $i) {
            $this->post(route('voting.vote', [$round, $v['a']->code]), ['email' => "voter{$i}@example.org"])->assertSessionHasNoErrors();
        }

        $this->post(route('voting.vote', [$round, $v['a']->code]), ['email' => 'voter6@example.org'])->assertTooManyRequests();
    });

    it('stores salted hashes, never the email or IP address', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));
        castVote($round, $v['a'], 'private.person@example.org', '198.51.100.23', 'Mozilla/5.0 (Macintosh)');

        $row = (array) DB::table('public_votes')->first();
        $dump = json_encode($row);

        expect($dump)->not->toContain('private.person')->not->toContain('198.51.100.23')->not->toContain('Macintosh')
            ->and($row['email_domain'])->toBe('example.org')
            ->and(strlen((string) $row['email_hash']))->toBe(64)
            ->and(strlen((string) $row['ip_hash']))->toBe(64);
    });

    it('does not count votes confirmed after the vote closed, or with an expired link', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        app(RequestVote::class)->handle($round, $v['a']->code, 'late@example.org', '203.0.113.9', 'Mozilla/5.0');
        app(RequestVote::class)->handle($round, $v['b']->code, 'slow@example.org', '203.0.113.9', 'Mozilla/5.0');

        $this->travel(25)->hours();
        expect(app(ConfirmVote::class)->handle(voteToken('slow@example.org'), '203.0.113.9')->outcome)->toBe(VoteOutcome::Expired);

        app(CloseVotingRound::class)->handle($round->fresh(), null);
        expect(app(ConfirmVote::class)->handle(voteToken('late@example.org'), '203.0.113.9')->outcome)->toBe(VoteOutcome::Closed)
            ->and(PublicVote::query()->counted()->count())->toBe(0);

        $this->post(route('voting.vote', [$round, $v['a']->code]), ['email' => 'new@example.org'])->assertSessionHasErrors('email');
    });

    it('closes votes whose closing date passed', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition'], attributes: ['closes_at' => now()->addHour()]));

        $this->travel(2)->hours();
        $this->artisan('voting:sync')->assertSuccessful();

        expect($round->fresh()->status)->toBe(VotingStatus::Closed)
            ->and(Activity::query()->where('event', 'voting_closed')->exists())->toBeTrue();
    });
});

describe('the public pages', function () {
    it('keeps photographers anonymous until the results unless the round names them', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        $response = $this->get(route('voting.round', $round))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Voting/Round')
            ->has('categories', 2)
            ->where('categories.0.slug', 'street')
            ->has('categories.0.entries', 3)
            ->where('categories.0.entries.0.photographer', null)
            ->where('categories.0.entries.0.votes', null)); // counts hidden by default
        expect($response->getContent())->not->toContain('Monsoon Market Photographer');

        $this->get(route('voting.entry', [$round, $v['a']->code]))->assertInertia(fn (Assert $page) => $page->where('entry.photographer', null));
        $this->get(route('voting.entry', [$round, $v['e']->code]))->assertNotFound(); // not in the pool

        $round->update(['show_photographers' => true]);
        $this->get(route('voting.entry', [$round, $v['a']->code]))->assertInertia(fn (Assert $page) => $page
            ->where('entry.photographer.name', 'Monsoon Market Photographer'));

        $round->update(['show_photographers' => false]);
        $v['edition']->forceFill(['results_published_at' => now()])->save();
        $this->get(route('voting.entry', [$round, $v['a']->code]))->assertInertia(fn (Assert $page) => $page
            ->where('entry.photographer.name', 'Monsoon Market Photographer'));
    });

    it('links the open vote from the menu and the home page', function () {
        $v = votingEdition();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('peoplesChoice', null));

        $round = openRound(votingRound($v['edition']));

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('peoplesChoice.url', route('voting.round', $round)));
        $this->get('/vote')->assertRedirect(route('voting.round', $round));
    });

    it('drops entries that were disqualified after the vote opened', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));
        castVote($round, $v['c'], 'fan@example.org');

        $v['c']->forceFill(['status' => EntryStatus::Disqualified])->save();

        $this->get(route('voting.entry', [$round, $v['c']->code]))->assertNotFound();
        $this->get(route('voting.round', $round))->assertInertia(fn (Assert $page) => $page->has('categories.0.entries', 2));
        expect(collect(app(VoteTally::class)->overall($round))->pluck('poolEntry.entry_id'))->not->toContain($v['c']->id);
    });
});

describe('fraud review and results', function () {
    it('flags clusters: one IP, a repeated or missing browser signature', function () {
        config(['voting.flags.burst_votes' => 1000]); // every test vote lands within seconds; bursts are tested below
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        // Six voters behind one IP address, all for one entry.
        foreach (range(1, 6) as $i) {
            castVote($round, $v['a'], "farm{$i}@example.org", '198.51.100.7', 'Bot/1.0');
        }
        // A voter without a user agent; two ordinary voters on their own connections.
        castVote($round, $v['f'], 'script@example.org', '192.0.2.44', null);
        castVote($round, $v['b'], 'alice@example.org', '192.0.2.10');
        castVote($round, $v['g'], 'bob@example.net', '203.0.113.200');
        // One unusual browser carrying an entry from many networks: flagged. A common browser that
        // is only part of an entry's votes: not flagged.
        foreach (range(1, 8) as $i) {
            castVote($round, $v['g'], "headless{$i}@example.com", "10.{$i}.0.1", 'HeadlessChrome/99.0');
            castVote($round, $v['c'], "fan{$i}@example.com", "10.{$i}.1.1", 'Mozilla/5.0 (Common)');
            castVote($round, $v['c'], "other{$i}@example.com", "10.{$i}.2.1", "Mozilla/5.0 (Other {$i})");
        }
        castVote($round, $v['c'], 'other9@example.com', '10.9.2.1', 'Mozilla/5.0 (Other 9)'); // the common browser: 8 of 17

        $waiting = app(VoteScanner::class)->scan($round);

        $flagged = fn (string $email) => PublicVote::query()->where('email_hash', app(VoterFingerprint::class)->email($round, $email))->first()->flags ?? [];

        expect($waiting)->toBe(15)
            ->and($flagged('farm1@example.org'))->toContain(VoteFlag::SameIp->value)
            ->and($flagged('headless1@example.com'))->toBe([VoteFlag::SameUserAgent->value])
            ->and($flagged('fan1@example.com'))->toBe([])
            ->and($flagged('script@example.org'))->toBe([VoteFlag::NoUserAgent->value])
            ->and($flagged('alice@example.org'))->toBe([])
            ->and($flagged('bob@example.net'))->toBe([]);

        // Flagged votes go on counting until staff void them.
        expect(votesFor($round, $v['a']))->toBe(6);

        $this->actingAs(votingAdmin())->get(route('admin.editions.voting.review', [$v['edition'], $round]))->assertOk()
            ->assertSee('Same IP address')->assertSee('Largest clusters')->assertSee('example.org');
    });

    it('flags a burst of votes for one entry within minutes, not the same votes spread out', function () {
        config(['voting.flags.burst_votes' => 5, 'voting.flags.burst_minutes' => 10]);
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        // f: five votes in four minutes.
        foreach (range(1, 5) as $i) {
            castVote($round, $v['f'], "rush{$i}@example.org", "10.{$i}.3.1", "Mozilla/5.0 (Rush {$i})");
            $this->travel(1)->minute();
        }
        // b: five votes, half an hour apart.
        foreach (range(1, 5) as $i) {
            castVote($round, $v['b'], "calm{$i}@example.org", "10.{$i}.4.1", "Mozilla/5.0 (Calm {$i})");
            $this->travel(30)->minutes();
        }

        app(VoteScanner::class)->scan($round);
        $flags = fn (Entry $entry) => PublicVote::query()->where('entry_id', $entry->id)->pluck('flags')->map(fn ($f) => $f ?? [])->all();

        expect($flags($v['f']))->each->toBe([VoteFlag::Burst->value])
            ->and($flags($v['b']))->each->toBe([]);
    });

    it('recounts the result when votes are voided, and logs who did it and why', function () {
        $v = votingEdition();
        $round = openRound(votingRound($v['edition']));

        foreach (['a1', 'a2', 'a3'] as $name) {
            castVote($round, $v['a'], "{$name}@example.org", '198.51.100.'.random_int(1, 250));
        }
        foreach (['b1', 'b2'] as $name) {
            castVote($round, $v['b'], "{$name}@example.org", '192.0.2.'.random_int(1, 250));
        }

        expect(app(VoteTally::class)->leaders($round, $v['street']->id))->toBe([$v['a']->id]);

        $staff = votingAdmin();
        $two = PublicVote::query()->where('entry_id', $v['a']->id)->limit(2)->pluck('id')->all();

        $this->actingAs($staff)->post(route('admin.editions.voting.votes.void', [$v['edition'], $round]), ['votes' => $two, 'reason' => ''])
            ->assertSessionHasErrors('reason');
        expect(votesFor($round, $v['a']))->toBe(3);

        $this->post(route('admin.editions.voting.votes.void', [$v['edition'], $round]), ['votes' => $two, 'reason' => 'One household, confirmed in 40 seconds'])
            ->assertSessionHasNoErrors();

        expect(votesFor($round, $v['a']))->toBe(1)
            ->and(app(VoteTally::class)->leaders($round, $v['street']->id))->toBe([$v['b']->id])
            ->and(app(VoteTally::class)->ranking($round)[0]['entries'][0]['poolEntry']->entry_id)->toBe($v['b']->id);

        $log = Activity::query()->where('event', 'votes_voided')->sole();
        expect($log->causer_id)->toBe($staff->id)
            ->and($log->properties['reason'])->toBe('One household, confirmed in 40 seconds')
            ->and($log->properties['count'])->toBe(2);

        // Restoring needs a reason too and counts them again.
        $this->post(route('admin.editions.voting.votes.restore', [$v['edition'], $round]), ['votes' => $two, 'reason' => 'Checked: three flatmates'])
            ->assertSessionHasNoErrors();
        expect(votesFor($round, $v['a']))->toBe(3)
            ->and(Activity::query()->where('event', 'votes_restored')->exists())->toBeTrue();
    });

    it('gives the People\'s Choice prize to the entry with the most votes, reusing Award', function () {
        $v = votingEdition();
        $prize = Prize::factory()->for($v['edition'])->create(['category_id' => null, 'title' => ['en' => "People's Choice Award"], 'rank' => 5]);
        $round = openRound(votingRound($v['edition'], attributes: ['prize_id' => $prize->id]));

        castVote($round, $v['a'], 'one@example.org');
        castVote($round, $v['f'], 'one@example.org');
        castVote($round, $v['f'], 'two@example.org');

        // Not while voting runs; not to an entry that is not first.
        expect(fn () => app(AwardPeoplesChoice::class)->handle($round, $v['f'], votingAdmin()))->toThrow(ValidationException::class);
        app(CloseVotingRound::class)->handle($round->fresh(), null);
        expect(fn () => app(AwardPeoplesChoice::class)->handle($round->fresh(), $v['a'], votingAdmin()))->toThrow(ValidationException::class);

        // The jury's award screen cannot assign it.
        expect(fn () => app(AssignAward::class)->handle($prize, $v['f'], ResultStage::Winner, [], votingAdmin()))->toThrow(ValidationException::class);

        $this->actingAs(votingAdmin())->post(route('admin.editions.voting.award', [$v['edition'], $round]), ['entry_id' => $v['f']->id])
            ->assertSessionHasNoErrors();

        $award = Award::query()->where('prize_id', $prize->id)->sole();
        expect($award->entry_id)->toBe($v['f']->id)
            ->and($award->getTranslation('citation', 'en'))->toBe('Chosen by the public with 2 confirmed votes.')
            ->and($v['f']->result()->first()->stage)->toBe(ResultStage::Winner);

        // It does not block publishing, and the ranking page shows it.
        expect(collect(app(ResultsChecklist::class)->check($v['edition']))->firstWhere('key', 'peoples_choice')['ok'])->toBeTrue();
        $this->get(route('admin.editions.voting.ranking', [$v['edition'], $round]))->assertOk()->assertSee("People's Choice Award");
    });

    it('can give the prize after the results are published: the winner is emailed and paid', function () {
        $v = votingEdition();
        $prize = Prize::factory()->for($v['edition'])->create(['category_id' => $v['nature']->id, 'title' => ['en' => "People's Choice — Nature"], 'rank' => 5, 'cash_amount' => 50000, 'currency' => 'USD']);
        $round = openRound(votingRound($v['edition'], attributes: ['prize_id' => $prize->id]));
        castVote($round, $v['g'], 'fan@example.org');
        app(CloseVotingRound::class)->handle($round->fresh(), null);

        expect(collect(app(ResultsChecklist::class)->check($v['edition']))->firstWhere('key', 'prizes')['detail'])->not->toContain('still open');

        $v['edition']->forceFill(['results_published_at' => now()])->save();
        app(AwardPeoplesChoice::class)->handle($round->fresh(), $v['g'], votingAdmin());

        expect(PrizePayout::query()->where('user_id', $v['g']->user_id)->value('amount'))->toBe(50000);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'results.winner' && $mail->hasTo($v['g']->user->email));

        // Public: the winner is announced on the vote page.
        $this->get(route('voting.round', $round))->assertInertia(fn (Assert $page) => $page
            ->where('round.winner.code', $v['g']->code)->where('round.winner.prize', "People's Choice — Nature"));
    });
});

describe('admin', function () {
    it('creates, edits and lists public votes', function () {
        $v = votingEdition();
        $prize = Prize::factory()->for($v['edition'])->create(['category_id' => null, 'title' => ['en' => "People's Choice Award"]]);
        $staff = votingAdmin();

        $this->actingAs($staff)->get(route('admin.editions.voting.create', $v['edition']))->assertOk()->assertSee('New public vote');

        $this->post(route('admin.editions.voting.store', $v['edition']), [
            'name' => ['en' => "People's Choice 2026"], 'pool' => 'finalists', 'opens_at' => '', 'closes_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'votes_per_voter' => 1, 'show_live_counts' => '1', 'prize_id' => $prize->id,
        ])->assertSessionHasNoErrors();

        $round = PublicVotingRound::query()->sole();
        expect($round->slug)->toBe('peoples-choice-2026')
            ->and($round->show_live_counts)->toBeTrue()
            ->and($round->prize_id)->toBe($prize->id);

        // A prize can be decided by one vote only.
        $this->post(route('admin.editions.voting.store', $v['edition']), [
            'name' => ['en' => 'Second'], 'pool' => 'finalists', 'closes_at' => now()->addWeek()->format('Y-m-d\TH:i'), 'votes_per_voter' => 1, 'prize_id' => $prize->id,
        ])->assertSessionHasErrors('prize_id');

        $this->get(route('admin.editions.voting.index', $v['edition']))->assertOk()->assertSee("People's Choice 2026");
        $this->get(route('admin.editions.voting.show', [$v['edition'], $round]))->assertOk()->assertSee('Open voting');
        $this->get(route('admin.editions.voting.edit', [$v['edition'], $round]))->assertOk();

        // Once open, the pool and the votes per voter are fixed.
        $this->post(route('admin.editions.voting.open', [$v['edition'], $round]))->assertSessionHasNoErrors();
        $this->put(route('admin.editions.voting.update', [$v['edition'], $round]), [
            'name' => ['en' => 'Renamed'], 'pool' => 'shortlisted', 'closes_at' => now()->addWeeks(2)->format('Y-m-d\TH:i'), 'votes_per_voter' => 3,
        ])->assertSessionHasNoErrors();

        expect($round->fresh())->pool->toBe(VotingPool::Finalists)->votes_per_voter->toBe(1)
            ->and($round->fresh()->title())->toBe('Renamed');
        $this->get(route('admin.editions.voting.ranking', [$v['edition'], $round]))->assertOk()->assertSee('Street');
        $this->get(route('admin.editions.results.index', $v['edition']))->assertOk()->assertSee("People's Choice");
    });

    it('lets support look but not change anything', function () {
        $v = votingEdition();
        $round = votingRound($v['edition']);
        $support = opsStaff(Role::Support);

        $this->actingAs($support)->get(route('admin.editions.voting.show', [$v['edition'], $round]))->assertOk();
        $this->post(route('admin.editions.voting.open', [$v['edition'], $round]))->assertForbidden();
        $this->post(route('admin.editions.voting.votes.void', [$v['edition'], $round]), ['votes' => [1], 'reason' => 'x'])->assertForbidden();
    });
});

it('purges unconfirmed votes and, after the retention period, the votes of closed rounds', function () {
    $this->app->instance(MultipartStorage::class, new FakeMultipartStorage);
    $v = votingEdition();
    $round = openRound(votingRound($v['edition']));
    castVote($round, $v['a'], 'kept@example.org');
    app(RequestVote::class)->handle($round, $v['b']->code, 'never@example.org', '203.0.113.5', 'Mozilla/5.0');

    $this->travel(9)->days();
    $this->artisan('privacy:retention')->assertSuccessful();
    expect(PublicVote::query()->count())->toBe(1);

    app(CloseVotingRound::class)->handle($round->fresh(), null);
    $this->travel(13)->months();
    $this->artisan('privacy:retention')->assertSuccessful();

    expect(PublicVote::query()->count())->toBe(0)
        ->and(votesFor($round, $v['a']))->toBe(1); // the count stays
});
