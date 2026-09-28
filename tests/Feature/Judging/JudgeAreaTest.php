<?php

use App\Actions\Judging\GenerateAssignments;
use App\Enums\RoundStatus;
use App\Enums\ScoringMethod;
use App\Enums\UploadStatus;
use App\Models\Category;
use App\Models\ConflictOfInterest;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\RoundAssignment;
use App\Models\Score;
use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/JudgingTestSupport.php';
require_once __DIR__.'/../../Support/BlindContract.php';

beforeEach(function () {
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}?sig=x");

    $this->edition = judgingEdition();
    $this->category = Category::factory()->for($this->edition)->create(['name' => 'Street']);
    $this->entries = submittedEntries($this->category, 6);
    $this->pii = [];

    // Real-looking entrant data and files, so leaks would be visible.
    foreach ($this->entries as $i => $entry) {
        $entry->user->forceFill(['name' => "Entrant Person {$i}", 'email' => "entrant{$i}@private.test", 'country' => 'NP'])->save();
        $entry->forceFill(['title' => "Visible Title {$i}"])->save();
        $upload = Upload::factory()->for($entry->user)->status(UploadStatus::Ready)->create([
            'edition_id' => $this->edition->id, 'category_id' => $this->category->id,
            'original_name' => "DSC_secret_{$i}.NEF", 'width' => 3000, 'height' => 2000,
            'meta' => ['camera_make' => 'SecretCam', 'gps_present' => true],
        ]);
        $entry->images()->create(['upload_id' => $upload->id, 'position' => 1, 'caption' => "Caption {$i}", 'location' => 'Hidden Village']);
        array_push($this->pii, $entry->user->name, $entry->user->email, $upload->original_name, 'SecretCam', 'Hidden Village', $upload->path);
    }

    $this->judges = judgesFor($this->edition, 3);
    $this->round = makeRound($this->edition, $this->category, 2, ['show_captions' => false]);
    app(GenerateAssignments::class)->handle($this->round);
    $this->round->forceFill(['status' => RoundStatus::Open])->save();
    $this->me = $this->judges[0];
});

function myAssignment(Judge $judge, JudgingRound $round): RoundAssignment
{
    return RoundAssignment::query()->where('round_id', $round->id)->where('judge_id', $judge->id)->orderBy('id')->firstOrFail();
}

// --- Blind contract ------------------------------------------------------------------

it('keeps every judge endpoint blind', function () {
    $this->me->update(['is_chair' => true]);
    $assignment = myAssignment($this->me, $this->round);
    Score::query()->create(['round_id' => $this->round->id, 'judge_id' => $this->judges[1]->id, 'entry_id' => $assignment->entry_id, 'flagged' => true, 'comment' => 'Looks staged']);

    $this->actingAs($this->me->user);

    assertBlind($this->get(route('judge.dashboard'))->assertOk(), $this->pii);
    assertBlind($this->get(route('judge.rounds.show', $this->round))->assertOk(), $this->pii);
    assertBlind($this->getJson(route('judge.rounds.entries', $this->round))->assertOk(), $this->pii);
    assertBlind($this->getJson(route('judge.rounds.entries', [$this->round, 'filter' => 'flagged']))->assertOk(), $this->pii);
    assertBlind($this->putJson(route('judge.rounds.score', [$this->round, $assignment->id]), ['value' => 7, 'comment' => 'Strong'])->assertOk(), $this->pii);
    assertBlind($this->get(route('judge.rounds.summary', $this->round))->assertOk(), $this->pii);
    assertBlind($this->get(route('judge.rounds.chair', $this->round))->assertOk(), $this->pii);

    $rank = makeRound($this->edition, $this->category, null, ['name' => 'Final', 'sequence' => 2, 'method' => ScoringMethod::Rank]);
    DB::table('round_entries')->insert(collect($this->entries)->take(3)->map(fn (Entry $e) => ['round_id' => $rank->id, 'entry_id' => $e->id, 'created_at' => now(), 'updated_at' => now()])->all());
    collect($this->entries)->take(3)->each(fn (Entry $e) => RoundAssignment::query()->create(['round_id' => $rank->id, 'judge_id' => $this->me->id, 'entry_id' => $e->id]));
    $rank->forceFill(['status' => RoundStatus::Open])->save();

    assertBlind($this->get(route('judge.rounds.show', $rank))->assertOk(), $this->pii);
});

it('shows only what the round allows, with short-lived signed previews', function () {
    $entry = $this->actingAs($this->me->user)->getJson(route('judge.rounds.entries', $this->round))->json('data.0');

    expect(array_keys($entry))->toBe(['id', 'code', 'category', 'isSeries', 'title', 'statement', 'images', 'score'])
        ->and($entry['category'])->toBe('Street')
        ->and($entry['title'])->toStartWith('Visible Title')
        ->and($entry['images'][0]['caption'])->toBeNull() // captions hidden in this round
        ->and($entry['images'][0]['ratio'])->toBe(1.5)
        ->and($entry['images'][0]['preview'])->toStartWith('https://signed.test/previews/');

    $this->round->update(['show_titles' => false, 'show_captions' => true]);
    $entry = $this->getJson(route('judge.rounds.entries', $this->round))->json('data.0');
    expect($entry['title'])->toBeNull()->and($entry['images'][0]['caption'])->toStartWith('Caption');
});

// --- Access -----------------------------------------------------------------------------

it('lists only the judge\'s own assignments and paginates them', function () {
    $response = $this->actingAs($this->me->user)->getJson(route('judge.rounds.entries', [$this->round, 'per_page' => 2]))->assertOk();
    $mine = RoundAssignment::query()->where('judge_id', $this->me->id)->pluck('id')->all();

    expect($response->json('pagination.total'))->toBe(count($mine))
        ->and($response->json('pagination.lastPage'))->toBe((int) ceil(count($mine) / 2))
        ->and($response->json('data'))->toHaveCount(2)
        ->and(collect($response->json('data'))->pluck('id')->diff($mine))->toBeEmpty();

    // The order is stable between requests.
    expect($this->getJson(route('judge.rounds.entries', [$this->round, 'per_page' => 2]))->json('data.*.id'))->toBe($response->json('data.*.id'));
});

it('refuses other judges\' assignments, unopened and closed rounds, and non-judges', function () {
    $other = RoundAssignment::query()->where('round_id', $this->round->id)->where('judge_id', $this->judges[1]->id)->firstOrFail();

    $this->actingAs($this->me->user)->putJson(route('judge.rounds.score', [$this->round, $other->id]), ['value' => 5])->assertNotFound();
    expect(Score::query()->count())->toBe(0);

    foreach ([RoundStatus::Draft, RoundStatus::Closed, RoundStatus::Finalized] as $status) {
        $this->round->forceFill(['status' => $status])->save();
        $this->actingAs($this->me->user)->get(route('judge.rounds.show', $this->round))->assertNotFound();
        $this->actingAs($this->me->user)->getJson(route('judge.rounds.entries', $this->round))->assertNotFound();
    }

    $this->round->forceFill(['status' => RoundStatus::Open])->save();

    // A judge of another edition, an inactive judge, a photographer.
    $stranger = judgesFor(Edition::factory()->create(), 1)[0];
    $this->actingAs($stranger->user)->getJson(route('judge.rounds.entries', $this->round))->assertNotFound();

    $this->judges[2]->update(['is_active' => false]);
    $this->actingAs($this->judges[2]->user)->getJson(route('judge.rounds.entries', $this->round))->assertNotFound();

    $this->actingAs($this->entries[0]->user)->get(route('judge.rounds.show', $this->round))->assertForbidden();

    // Only the chair has the chair view.
    $this->actingAs($this->me->user)->get(route('judge.rounds.chair', $this->round))->assertNotFound();
});

// --- Scoring ----------------------------------------------------------------------------

it('saves scores within the scale, updates counts and ignores stale retries', function () {
    $assignment = myAssignment($this->me, $this->round);
    $url = route('judge.rounds.score', [$this->round, $assignment->id]);
    $this->actingAs($this->me->user);

    $this->putJson($url, ['value' => 11])->assertUnprocessable()->assertJsonValidationErrors('value');
    $this->putJson($url, ['value' => 0])->assertUnprocessable();

    $this->putJson($url, ['value' => 8, 'revision' => 2000])->assertOk()->assertJsonPath('score.value', 8)->assertJsonPath('counts.scored', 1);
    // A comment and flag alone keep the value.
    $this->putJson($url, ['comment' => ' Nice light ', 'flagged' => true, 'revision' => 3000])->assertOk()
        ->assertJsonPath('score.value', 8)->assertJsonPath('score.comment', 'Nice light')->assertJsonPath('counts.flagged', 1);
    // An older offline change arriving late is ignored.
    $this->putJson($url, ['value' => 2, 'revision' => 2500])->assertOk()->assertJsonPath('score.value', 8);

    $score = Score::query()->sole();
    expect($score->value)->toBe(8)->and($score->client_revision)->toBe(3000);

    $this->getJson(route('judge.rounds.entries', [$this->round, 'filter' => 'scored']))->assertJsonCount(1, 'data');
    $this->getJson(route('judge.rounds.entries', [$this->round, 'filter' => 'unscored']))->assertJsonPath('pagination.total', RoundAssignment::query()->where('judge_id', $this->me->id)->count() - 1);

    // Locked once the round closes.
    $this->round->forceFill(['status' => RoundStatus::Closed])->save();
    $this->putJson($url, ['value' => 3])->assertNotFound();
    expect(Score::query()->sole()->value)->toBe(8);

    expect(DB::table('judge_activity')->where('judge_id', $this->me->id)->value('scores_saved'))->toBe(3);
});

it('saves a batch of queued changes and rejects what is not the judge\'s', function () {
    $mine = RoundAssignment::query()->where('round_id', $this->round->id)->where('judge_id', $this->me->id)->orderBy('id')->take(2)->get();
    $theirs = RoundAssignment::query()->where('round_id', $this->round->id)->where('judge_id', $this->judges[1]->id)->firstOrFail();

    $response = $this->actingAs($this->me->user)->putJson(route('judge.rounds.scores', $this->round), ['changes' => [
        ['id' => $mine[0]->id, 'value' => 6, 'revision' => 100],
        ['id' => $mine[1]->id, 'flagged' => true, 'comment' => 'Check', 'revision' => 100],
        ['id' => $mine[1]->id, 'value' => 99, 'revision' => 101],
        ['id' => $theirs->id, 'value' => 4, 'revision' => 100],
    ]])->assertOk();

    assertBlind($response, $this->pii);

    expect(collect($response->json('saved'))->pluck('id')->all())->toBe([$mine[0]->id, $mine[1]->id])
        ->and(collect($response->json('rejected'))->pluck('id')->all())->toBe([$mine[1]->id, $theirs->id])
        ->and($response->json('counts.scored'))->toBe(1)
        ->and($response->json('counts.flagged'))->toBe(1)
        ->and(Score::query()->where('judge_id', $this->judges[1]->id)->exists())->toBeFalse();
});

it('accepts yes / no rounds', function () {
    $this->round->update(['method' => ScoringMethod::YesNo]);
    $url = route('judge.rounds.score', [$this->round, myAssignment($this->me, $this->round)->id]);

    $this->actingAs($this->me->user)->putJson($url, ['value' => 1])->assertOk();
    $this->putJson($url, ['value' => 2])->assertUnprocessable();
});

it('saves a full ranking order', function () {
    $rank = makeRound($this->edition, $this->category, null, ['name' => 'Final', 'sequence' => 2, 'method' => ScoringMethod::Rank]);
    $ids = collect($this->entries)->take(3)->map(fn (Entry $e) => RoundAssignment::query()->create(['round_id' => $rank->id, 'judge_id' => $this->me->id, 'entry_id' => $e->id])->id);
    $rank->forceFill(['status' => RoundStatus::Open])->save();

    $this->actingAs($this->me->user)->get(route('judge.rounds.show', $rank))
        ->assertInertia(fn (Assert $page) => $page->component('Judge/Ranking')->has('ranking', 3));

    $order = $ids->reverse()->values()->all();
    $this->putJson(route('judge.rounds.rank', $rank), ['order' => $order])->assertOk();

    expect(Score::query()->where('round_id', $rank->id)->orderBy('value')->pluck('entry_id')->all())
        ->toBe(collect($order)->map(fn ($id) => RoundAssignment::query()->find($id)->entry_id)->all());

    $this->putJson(route('judge.rounds.rank', $rank), ['order' => array_slice($order, 0, 2)])->assertUnprocessable();
});

it('lets a judge declare a conflict and moves the entry on', function () {
    $assignment = myAssignment($this->me, $this->round);

    $this->actingAs($this->me->user)->post(route('judge.rounds.conflict', [$this->round, $assignment->id]), ['reason' => 'I know this place and the maker'])
        ->assertRedirect();

    expect(ConflictOfInterest::query()->sole()->declared_by)->toBe('judge')
        ->and(RoundAssignment::query()->find($assignment->id))->toBeNull()
        ->and(RoundAssignment::query()->where('round_id', $this->round->id)->where('entry_id', $assignment->entry_id)->count())->toBe(2);
});

it('shows my open rounds with progress on the dashboard', function () {
    $this->actingAs($this->me->user)->putJson(route('judge.rounds.score', [$this->round, myAssignment($this->me, $this->round)->id]), ['value' => 5]);

    $this->get(route('judge.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('Judge/Dashboard')
        ->has('rounds', 1)
        ->where('rounds.0.scored', 1)
        ->where('rounds.0.assigned', RoundAssignment::query()->where('judge_id', $this->me->id)->count()));

    // Shared account props are minimal in the judging area.
    $this->get(route('judge.dashboard'))->assertInertia(fn (Assert $page) => $page->missing('auth.user.email'));
});
