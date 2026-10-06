<?php

use App\Enums\CategoryType;
use App\Enums\EntryStatus;
use App\Enums\ResultStage;
use App\Enums\UploadStatus;
use App\Models\Award;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\EntryResult;
use App\Models\Prize;
use App\Models\Upload;
use App\Models\User;
use App\Services\Uploads\UploadFiles;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TestImages;

/*
 * A judged edition for the gallery and press tests (loaded with require_once):
 * Street (single images) with a winner, an honorable mention, a finalist, an entry that was
 * not selected and a disqualified former finalist; plus an overall prize won by the winner.
 * Image files go to the faked upload disks.
 */

function fakeGalleryDisks(): void
{
    Storage::fake('s3_private');
    Storage::fake('s3_public');
    Storage::fake('public');
    Storage::fake('local');
}

function galleryImage(Entry $entry, int $position = 1, int $seed = 1): EntryImage
{
    $upload = Upload::factory()->status(UploadStatus::Ready)->create([
        'user_id' => $entry->user_id,
        'edition_id' => $entry->edition_id,
        'category_id' => $entry->category_id,
        'width' => 1200,
        'height' => 800,
    ]);

    $keys = UploadFiles::derivativeKeys($upload->id);
    $jpeg = TestImages::jpeg(1200, 800, 'colour', $seed);
    Storage::disk('s3_private')->put($keys['preview'], $jpeg);
    Storage::disk('s3_private')->put($upload->path, $jpeg);
    Storage::disk('s3_public')->put($keys['public'], $jpeg);

    return $entry->images()->create(['upload_id' => $upload->id, 'position' => $position, 'title' => null]);
}

/**
 * @return array{edition: Edition, category: Category, winner: Entry, mention: Entry, finalist: Entry, notSelected: Entry, disqualified: Entry, first: Prize, overall: Prize}
 */
function galleryEdition(int $year = 2026, bool $published = true): array
{
    $edition = Edition::factory()->create(['year' => $year, 'name' => "Photo Awards {$year}"]);
    $category = Category::factory()->for($edition)->create(['name' => 'Street', 'slug' => 'street', 'type' => CategoryType::Single]);

    $make = function (string $title, ResultStage $stage, int $rank, EntryStatus $status = EntryStatus::Submitted) use ($edition, $category): Entry {
        $user = User::factory()->create(['name' => "{$title} Photographer", 'country' => 'BD']);
        $entry = Entry::factory()->for($user)->for($category)->status($status)->create(['title' => $title]);
        $entry->forceFill(['submitted_at' => now()->subMonths(2)])->save();
        EntryResult::query()->create(['entry_id' => $entry->id, 'edition_id' => $edition->id, 'stage' => $stage, 'computed_stage' => $stage, 'rank' => $rank]);
        galleryImage($entry, 1, $rank);

        return $entry;
    };

    $winner = $make('Monsoon Market', ResultStage::Winner, 1);
    $mention = $make('Rickshaw Rain', ResultStage::HonorableMention, 2);
    $finalist = $make('Night Ferry', ResultStage::Finalist, 3);
    $notSelected = $make('Tea Stall', ResultStage::NotSelected, 4);
    $disqualified = $make('Borrowed Light', ResultStage::Finalist, 5, EntryStatus::Disqualified);

    $first = Prize::factory()->for($edition)->create(['category_id' => $category->id, 'title' => ['en' => 'Street — First Prize'], 'rank' => 1]);
    $hm = Prize::factory()->for($edition)->create(['category_id' => $category->id, 'title' => ['en' => 'Street — Honorable Mention'], 'rank' => 4]);
    $overall = Prize::factory()->for($edition)->create(['category_id' => null, 'title' => ['en' => 'Photographer of the Year'], 'rank' => 1]);

    Award::query()->create(['edition_id' => $edition->id, 'prize_id' => $first->id, 'entry_id' => $winner->id, 'level' => 'winner', 'citation' => ['en' => 'Patient and precise.']]);
    Award::query()->create(['edition_id' => $edition->id, 'prize_id' => $hm->id, 'entry_id' => $mention->id, 'level' => 'honorable_mention', 'citation' => ['en' => 'Quiet and true.']]);
    Award::query()->create(['edition_id' => $edition->id, 'prize_id' => $overall->id, 'entry_id' => $winner->id, 'level' => 'winner', 'citation' => ['en' => 'The image of the year.']]);

    if ($published) {
        $edition->forceFill(['results_published_at' => now()->subDay()])->save();
    }

    return compact('edition', 'category', 'winner', 'mention', 'finalist', 'notSelected', 'disqualified', 'first') + ['overall' => $overall];
}
