<?php

use App\Enums\EmailStatus;
use App\Enums\EntryStatus;
use App\Enums\UploadStatus;
use App\Models\EmailLog;
use App\Models\Upload;
use App\Models\User;
use App\Services\Uploads\FakeMultipartStorage;
use App\Services\Uploads\MultipartStorage;
use App\Settings\RetentionSettings;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Operations/OperationsTestSupport.php';

beforeEach(function () {
    $this->storage = new FakeMultipartStorage;
    $this->app->instance(MultipartStorage::class, $this->storage);
});

function retention(?int $months, ?int $days): void
{
    $settings = app(RetentionSettings::class);
    $settings->purge_originals_after_months = $months;
    $settings->purge_logs_after_days = $days;
    $settings->save();
}

it('does nothing while retention is off (the default)', function () {
    EmailLog::query()->create(['email' => 'a@example.com', 'status' => EmailStatus::Sent])->forceFill(['created_at' => now()->subYears(5)])->save();

    $this->artisan('privacy:retention')->assertSuccessful();

    expect(EmailLog::query()->count())->toBe(1)->and($this->storage->deleted)->toBe([]);
});

it('deletes logs older than the configured days', function () {
    retention(null, 90);
    EmailLog::query()->create(['email' => 'old@example.com', 'status' => EmailStatus::Sent])->forceFill(['created_at' => now()->subDays(91)])->save();
    EmailLog::query()->create(['email' => 'new@example.com', 'status' => EmailStatus::Sent]);
    activity('test')->log('old entry');
    Activity::query()->update(['created_at' => now()->subDays(100)]);
    activity('test')->log('new entry');

    $this->artisan('privacy:retention', ['--dry-run' => true])->expectsOutputToContain('log rows deleted: 2');
    expect(EmailLog::query()->count())->toBe(2);

    $this->artisan('privacy:retention')->assertSuccessful();

    expect(EmailLog::query()->pluck('email')->all())->toBe(['new@example.com'])
        ->and(Activity::query()->pluck('description')->all())->toBe(['new entry']);
});

it('purges originals of non-selected entries months after results, keeping derivatives', function () {
    retention(6, null);
    $edition = emailEdition(now()->addDays(10)->toDateTimeString(), ['results' => now()->subMonths(7)->toDateTimeString()], 2026);
    $user = User::factory()->create();

    $make = function (EntryStatus $status) use ($user, $edition) {
        $entry = entryFor($user, $edition, $status);
        $upload = Upload::factory()->for($user)->status(UploadStatus::Ready)->create(['edition_id' => $edition->id, 'category_id' => $entry->category_id]);
        $entry->images()->create(['upload_id' => $upload->id, 'position' => 1]);

        return $upload;
    };

    $kept = $make(EntryStatus::Submitted);
    $rejected = $make(EntryStatus::Rejected);
    $orphan = Upload::factory()->for($user)->status(UploadStatus::Ready)->create(['edition_id' => $edition->id]);

    $this->artisan('privacy:retention')->assertSuccessful();

    expect($this->storage->deleted)->toEqualCanonicalizing([$rejected->path, $orphan->path])
        ->and($rejected->fresh()->original_purged_at)->not->toBeNull()
        ->and($kept->fresh()->original_purged_at)->toBeNull()
        ->and(Upload::query()->count())->toBe(3); // rows and derivatives stay

    // Running again does not touch them twice.
    $this->artisan('privacy:retention');
    expect($this->storage->deleted)->toHaveCount(2);
});

it('waits the configured months after results', function () {
    retention(12, null);
    $edition = emailEdition(now()->addDays(10)->toDateTimeString(), ['results' => now()->subMonths(7)->toDateTimeString()], 2026);
    Upload::factory()->status(UploadStatus::Ready)->create(['edition_id' => $edition->id]);

    $this->artisan('privacy:retention');

    expect($this->storage->deleted)->toBe([]);
});
