<?php

require_once __DIR__.'/../Gallery/GallerySupport.php';

use App\Enums\CategoryType;
use App\Enums\EntryStatus;
use App\Enums\RoundStage;
use App\Enums\RoundStatus;
use App\Enums\ScoringMethod;
use App\Enums\VotingPool;
use App\Mail\TemplateMail;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\JudgingRound;
use App\Models\PublicVotingRound;
use App\Models\RoundEntry;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/*
 * A judged edition for the People's Choice tests (loaded with require_once). Street has
 * three finalists (a, b, c), one shortlisted entry (d) and one not selected (e); Nature has
 * two finalists (f, g). Each category has one finalized shortlist round: the advanced
 * entries became finalists, the others stayed shortlisted.
 */

/**
 * @return array{edition: Edition, street: Category, nature: Category, rounds: list<JudgingRound>, a: Entry, b: Entry, c: Entry, d: Entry, e: Entry, f: Entry, g: Entry}
 */
function votingEdition(int $year = 2026, RoundStatus $judging = RoundStatus::Finalized): array
{
    $edition = Edition::factory()->create(['year' => $year, 'name' => "Photo Awards {$year}"]);
    $street = Category::factory()->for($edition)->create(['name' => 'Street', 'slug' => 'street', 'type' => CategoryType::Single, 'sort_order' => 1]);
    $nature = Category::factory()->for($edition)->create(['name' => 'Nature', 'slug' => 'nature', 'type' => CategoryType::Single, 'sort_order' => 2]);

    $entry = function (Category $category, string $title, int $seed) {
        $user = User::factory()->create(['name' => "{$title} Photographer", 'country' => 'BD']);
        $entry = Entry::factory()->for($user)->for($category)->status(EntryStatus::Submitted)->create(['title' => $title]);
        galleryImage($entry, 1, $seed);

        return $entry;
    };

    $a = $entry($street, 'Monsoon Market', 1);
    $b = $entry($street, 'Rickshaw Rain', 2);
    $c = $entry($street, 'Night Ferry', 3);
    $d = $entry($street, 'Tea Stall', 4);
    $e = $entry($street, 'Empty Lane', 5);
    $f = $entry($nature, 'Heron at Dawn', 6);
    $g = $entry($nature, 'Mangrove Tide', 7);

    $round = function (Category $category, array $advanced, array $stayed) use ($edition, $judging): JudgingRound {
        $round = new JudgingRound(['name' => "{$category->name} — shortlist", 'category_id' => $category->id, 'stage' => RoundStage::Shortlist,
            'method' => ScoringMethod::Score, 'scale_min' => 1, 'scale_max' => 10, 'advance_rule' => 'manual']);
        $round->edition_id = $edition->id;
        $round->sequence = 1;
        $round->save();
        $round->forceFill(['status' => $judging])->save();

        foreach ([...$advanced, ...$stayed] as $i => $entry) {
            RoundEntry::query()->forceCreate([
                'round_id' => $round->id, 'entry_id' => $entry->id, 'final_score' => 9 - $i, 'final_rank' => $i + 1,
                'advanced_at' => in_array($entry, $advanced, true) ? now()->subDay() : null,
            ]);
        }

        return $round;
    };

    $rounds = [$round($street, [$a, $b, $c], [$d]), $round($nature, [$f, $g], [])];

    return compact('edition', 'street', 'nature', 'rounds', 'a', 'b', 'c', 'd', 'e', 'f', 'g');
}

/**
 * A public vote of the edition (draft unless opened by the test).
 *
 * @param  array<string, mixed>  $attributes
 */
function votingRound(Edition $edition, VotingPool $pool = VotingPool::Finalists, array $attributes = []): PublicVotingRound
{
    $round = new PublicVotingRound([
        'name' => ['en' => "People's Choice {$edition->year}"],
        'pool' => $pool,
        'opens_at' => null,
        'closes_at' => now()->addDays(10),
        ...$attributes,
    ]);
    $round->edition_id = $edition->id;
    $round->save();

    return $round;
}

/**
 * The confirmation link token from the last vote email sent to an address.
 */
function voteToken(string $email): string
{
    $mail = Mail::queued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'voting.confirm_vote' && $mail->hasTo($email))->last();
    expect($mail)->not->toBeNull();

    return (string) str($mail->data['confirm_url'])->afterLast('/');
}
