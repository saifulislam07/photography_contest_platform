<?php

use App\Enums\EntryStatus;
use App\Enums\ExportType;
use App\Enums\OrderStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Jobs\GenerateExport;
use App\Mail\TemplateMail;
use App\Models\Coupon;
use App\Models\Export;
use App\Models\Refund;
use App\Models\User;
use App\Services\Reports\FinanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/OperationsTestSupport.php';

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    fakePrivateMedia();
    $this->travelTo(CarbonImmutable::parse('2027-02-15 12:00:00'));

    $this->edition = emailEdition(now()->addDays(30)->toDateTimeString());
    $this->bd = User::factory()->create(['country' => 'BD', 'email' => 'bd@example.com']);
    $this->us = User::factory()->create(['country' => 'US', 'email' => 'us@example.com']);

    $entryA = entryFor($this->bd, $this->edition, EntryStatus::Submitted);
    $entryB = entryFor($this->us, $this->edition, EntryStatus::Submitted);
    $coupon = Coupon::factory()->for($this->edition)->create(['code' => 'EARLY10']);

    $this->orderA = paidOrderFor($this->bd, $this->edition, [$entryA], 'BDT', 90000, now()->subDays(2), 'bkash', 10000, $coupon->id);
    paidOrderFor($this->bd, $this->edition, [], 'BDT', 50000, now()->subDay(), 'sslcommerz');
    paidOrderFor($this->us, $this->edition, [$entryB], 'USD', 2000, now()->subDays(3), 'intl_card');
    paidOrderFor($this->us, $this->edition, [], 'USD', 9999, now()->subDays(90), 'intl_card'); // outside the range

    Refund::query()->forceCreate([
        'order_id' => $this->orderA->id, 'payment_id' => $this->orderA->payments()->value('id'),
        'amount' => 30000, 'currency' => 'BDT', 'reason' => 'Duplicate', 'status' => RefundStatus::Succeeded, 'processed_at' => now()->subDay(),
    ]);
    $this->orderA->forceFill(['status' => OrderStatus::PartiallyRefunded])->save();
});

it('computes gross, refunds and net per currency without mixing them', function () {
    $report = new FinanceReport(now()->subDays(29)->toImmutable(), now()->toImmutable());

    expect($report->totals())->toBe([
        ['currency' => 'BDT', 'orders' => 2, 'gross' => 140000, 'discount' => 10000, 'refunds' => 30000, 'net' => 110000],
        ['currency' => 'USD', 'orders' => 1, 'gross' => 2000, 'discount' => 0, 'refunds' => 0, 'net' => 2000],
    ]);

    expect(collect($report->byGateway())->pluck('gross', 'gateway')->all())->toMatchArray(['bkash' => 90000, 'sslcommerz' => 50000, 'intl_card' => 2000])
        ->and(collect($report->byCountry())->pluck('gross', 'country')->all())->toBe(['BD' => 140000, 'US' => 2000])
        ->and($report->byCoupon())->toBe([['coupon' => 'EARLY10', 'currency' => 'BDT', 'orders' => 1, 'discount' => 10000, 'gross' => 90000]])
        ->and(collect($report->byCategory())->sum('entries'))->toBe(2)
        ->and(collect($report->byDay())->pluck('day')->unique()->count())->toBe(3);
});

it('shows reports to finance and managers only', function () {
    $this->actingAs(opsStaff(Role::Finance))->get(route('admin.reports.index'))
        ->assertOk()->assertSee('EARLY10')->assertSee('Duplicate')->assertSee('BDT 1,100');

    $this->actingAs(opsStaff(Role::ContestManager))->get(route('admin.reports.index'))->assertOk();
    $this->actingAs(opsStaff(Role::Support))->get(route('admin.reports.index'))->assertForbidden();
});

it('generates CSV exports on the queue and emails the requester', function () {
    $finance = opsStaff(Role::Finance);

    $this->actingAs($finance)->post(route('admin.reports.export'), [
        'type' => 'orders', 'format' => 'csv', 'from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString(),
    ])->assertRedirect(route('admin.exports.index'));

    $export = Export::query()->sole();
    expect($export->status)->toBe('ready')->and($export->rows)->toBe(3);

    // openspout starts CSV files with a UTF-8 BOM so Excel detects the encoding.
    $csv = (string) Storage::disk('local')->get($export->path);
    expect($csv)->toStartWith("\u{FEFF}");
    $lines = array_map(str_getcsv(...), array_filter(explode("\n", substr($csv, 3))));
    expect($lines[0][0])->toBe('Order')
        ->and(collect($lines)->skip(1)->pluck(4)->sort()->values()->all())->toBe(['bd@example.com', 'bd@example.com', 'us@example.com'])
        ->and(collect($lines)->skip(1)->pluck(10)->sort()->values()->all())->toBe(['2000', '50000', '90000']);

    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'export.ready'
        && $mail->hasTo($finance->email) && $mail->data['download_url'] === route('admin.exports.download', $export));

    $this->actingAs($finance)->get(route('admin.exports.download', $export))->assertOk()->assertDownload($export->filename());
    $this->actingAs(opsStaff(Role::Finance))->get(route('admin.exports.download', $export))->assertForbidden();
});

it('writes a valid XLSX summary with net figures', function () {
    $export = Export::query()->create([
        'user_id' => opsStaff(Role::Finance)->id, 'type' => ExportType::FinanceSummary, 'format' => 'xlsx',
        'filters' => ['from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString()],
    ]);

    dispatch_sync(new GenerateExport($export));

    $path = Storage::disk('local')->path($export->fresh()->path);
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $strings = (string) $zip->getFromName('xl/sharedStrings.xml');
    $zip->close();

    expect($strings.$sheet)->toContain('Net')->toContain('By gateway')->toContain('110000');
});

it('exports the filtered entries for staff with entries.export', function () {
    $manager = opsStaff(Role::ContestManager);

    $this->actingAs($manager)->post(route('admin.entries.export'), ['edition' => $this->edition->id, 'country' => 'US', 'format' => 'csv'])
        ->assertRedirect();

    $csv = Storage::disk('local')->get(Export::query()->sole()->path);
    expect($csv)->toContain('us@example.com')->not->toContain('bd@example.com');

    $this->actingAs(opsStaff(Role::Support))->post(route('admin.entries.export'), ['format' => 'csv'])->assertForbidden();
    $this->actingAs(opsStaff(Role::ContestManager))->post(route('admin.reports.export'), [
        'type' => 'orders', 'format' => 'csv', 'from' => '2027-01-01', 'to' => '2027-02-01',
    ])->assertForbidden();
});

it('prunes exports and their files after a week', function () {
    $this->actingAs(opsStaff(Role::Finance))->post(route('admin.reports.export'), [
        'type' => 'refunds', 'format' => 'csv', 'from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString(),
    ]);
    $export = Export::query()->sole();

    $this->travel(8)->days();
    $this->artisan('model:prune', ['--model' => [Export::class]]);

    expect(Export::query()->count())->toBe(0)->and(Storage::disk('local')->exists($export->path))->toBeFalse();
});
