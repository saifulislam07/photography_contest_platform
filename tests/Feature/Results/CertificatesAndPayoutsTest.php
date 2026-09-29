<?php

use App\Actions\Moderation\ModerateEntry;
use App\Actions\Privacy\EraseUser;
use App\Actions\Results\AssignAward;
use App\Actions\Results\PublishResults;
use App\Data\EditionSettings;
use App\Enums\ModerationAction;
use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use App\Enums\ResultStage;
use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\PrizePayout;
use App\Models\User;
use App\Services\Results\CertificateRenderer;
use App\Services\Uploads\FakeMultipartStorage;
use App\Services\Uploads\MultipartStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/ResultsTestSupport.php';

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    Storage::fake('public');
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}");

    ['edition' => $this->edition, 'entries' => $this->entries, 'first' => $this->first, 'mention' => $this->mention] = judgedEdition();
    $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
    $this->winner = $this->entries[0]->user;

    $assign = app(AssignAward::class);
    $assign->handle($this->first, $this->entries[0], ResultStage::Winner, ['en' => 'A decisive moment.'], $this->manager);
    $assign->handle($this->mention, $this->entries[1], ResultStage::HonorableMention, ['en' => 'Rain as a character.'], $this->manager);
});

function publish(): void
{
    app(PublishResults::class)->handle(test()->edition, test()->manager);
}

describe('certificates', function () {
    it('designs a template with a live PDF preview', function () {
        $this->actingAs($this->manager)->get(route('admin.editions.results.certificates.template', [$this->edition, 'winner']))
            ->assertOk()->assertSee('Certificate of Excellence')->assertSee('{{name}}', false);

        $preview = $this->get(route('admin.editions.results.certificates.preview', [$this->edition, 'winner']))->assertOk();
        expect($preview->headers->get('Content-Type'))->toBe('application/pdf')->and(substr((string) $preview->getContent(), 0, 5))->toBe('%PDF-');

        $this->put(route('admin.editions.results.certificates.template.update', [$this->edition, 'winner']), [
            'heading' => 'Award of Excellence',
            'body' => '{{name}} won {{award}}.',
            'orientation' => 'landscape',
            'font' => 'sans',
            'text_color' => '#111111',
            'accent_color' => '#0A5C36',
            'background' => UploadedFile::fake()->image('paper.png', 1200, 850),
            'layout' => CertificateTemplate::DEFAULT_LAYOUT,
            'signatures' => [['name' => 'Rina Chowdhury', 'title' => 'Chair of the jury', 'image' => UploadedFile::fake()->image('sig.png', 300, 100)], ['name' => '', 'title' => '']],
        ])->assertSessionHas('status');

        $template = CertificateTemplate::query()->sole();
        expect($template)->heading->toBe('Award of Excellence')->accent_color->toBe('#0a5c36')->font->toBe('sans')
            ->and($template->signatures)->toHaveCount(1);
        Storage::disk('public')->assertExists([$template->background_path, $template->signatures[0]['image_path']]);

        $this->get(route('admin.editions.results.certificates.preview', [$this->edition, 'winner']))->assertOk();
        $this->get(route('admin.editions.results.certificates.template', [$this->edition, 'no-such-type']))->assertNotFound();
    });

    it('issues verifiable certificates with a QR code link', function () {
        $this->edition->settings = new EditionSettings(participationCertificates: true);
        $this->edition->save();
        publish();

        $certificates = Certificate::query()->get()->keyBy('entry_id');
        expect($certificates)->toHaveCount(4)
            ->and($certificates[$this->entries[3]->id]->type->value)->toBe('participation');

        $certificate = $certificates[$this->entries[0]->id];
        expect($certificate->code)->toMatch('/^[A-HJ-NP-Z2-9]{10}$/')
            ->and($certificate->recipient_name)->toBe('Entrant 0')
            ->and($certificate->award_title)->toBe('Street — First Prize');

        // The QR code encodes the public check page.
        $qr = app(CertificateRenderer::class)->qr($certificate->verifyUrl());
        expect($qr)->toStartWith('<?xml')->toContain('<svg');

        $this->get(route('certificates.verify', strtolower($certificate->code)))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/VerifyCertificate')
                ->where('certificate.valid', true)
                ->where('certificate.name', 'Entrant 0')
                ->where('certificate.edition', 'Photo Awards 2028')
                ->where('certificate.entryTitle', 'Monsoon Market')
                ->where('certificate.award', 'Street — First Prize')
                ->where('certificate.type', 'Winner'));

        $this->get(route('certificates.verify', 'NOSUCHCODE'))->assertNotFound();
    });

    it('lets only the owner download it, and revokes it on disqualification', function () {
        publish();
        $certificate = Certificate::query()->where('entry_id', $this->entries[0]->id)->sole();

        $this->actingAs($this->winner)->get(route('account.certificates'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('certificates', 1)->where('certificates.0.code', $certificate->code));
        $this->get(route('account.certificates.download', $certificate))->assertOk()->assertDownload($certificate->filename());

        $this->actingAs($this->entries[1]->user)->get(route('account.certificates.download', $certificate))->assertNotFound();

        $this->actingAs($this->manager)->get(route('admin.editions.results.certificates', $this->edition))->assertOk()->assertSee($certificate->code);
        $this->get(route('admin.editions.results.certificates.download', [$this->edition, $certificate]))->assertOk();

        app(ModerateEntry::class)->handle($this->entries[0], ModerationAction::Disqualify, $this->manager, 'Composite image');

        $this->get(route('certificates.verify', $certificate->code))->assertInertia(fn (Assert $page) => $page->where('certificate.valid', false));
        $this->actingAs($this->winner)->get(route('account.certificates.download', $certificate))->assertNotFound();
    });

    it('removes certificate PDFs and payout details when the winner\'s account is erased', function () {
        publish();
        $certificate = Certificate::query()->where('entry_id', $this->entries[0]->id)->sole();
        PrizePayout::query()->sole()->forceFill(['details' => ['account_holder' => 'Entrant 0', 'email' => 'e0@wise.test']])->save();
        Storage::disk('local')->assertExists($certificate->pdf_path);
        $this->app->instance(MultipartStorage::class, new FakeMultipartStorage);

        app(EraseUser::class)->handle($this->winner);

        Storage::disk('local')->assertMissing($certificate->pdf_path);
        expect(PrizePayout::query()->where('user_id', $this->winner->id)->whereNotNull('details')->exists())->toBeFalse();
        $this->get(route('certificates.verify', $certificate->code))->assertNotFound(); // never paid → deleted with the entry
    });
});

describe('payouts', function () {
    beforeEach(function () {
        publish();
        $this->payout = PrizePayout::query()->sole();
    });

    it('takes the winner\'s details, encrypted at rest', function () {
        $this->actingAs($this->winner)->get(route('account.payouts.show', $this->payout))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('User/Payout')->where('payout.amount', 'USD 1,500')->where('payout.acceptsDetails', true)->has('methods', 5));

        $this->put(route('account.payouts.update', $this->payout), ['method' => 'bkash', 'details' => ['account_holder' => 'Entrant 0', 'number' => '12345']])
            ->assertSessionHasErrors('details.number');

        $this->put(route('account.payouts.update', $this->payout), ['method' => 'bank_transfer', 'details' => [
            'account_holder' => 'Entrant Zero', 'bank_name' => 'Dutch-Bangla Bank', 'account_number' => 'BD1234567890123456', 'swift' => 'DBBLBDDH',
        ]])->assertSessionHas('status', 'payout-details-saved');

        $payout = $this->payout->fresh();
        expect($payout->status)->toBe(PayoutStatus::DetailsReceived)
            ->and($payout->method)->toBe(PayoutMethod::BankTransfer)
            ->and($payout->details['account_number'])->toBe('BD1234567890123456');

        // Encrypted in the database; never in the activity log; masked in the panel.
        $raw = (string) DB::table('prize_payouts')->where('id', $payout->id)->value('details');
        expect($raw)->not->toContain('BD1234567890123456')->not->toContain('Dutch-Bangla')
            ->and(json_decode((string) decrypt($raw, false), true)['swift'])->toBe('DBBLBDDH');
        expect(DB::table('activity_log')->where('properties', 'like', '%1234567890%')->exists())->toBeFalse();

        $this->get(route('account.payouts.show', $payout))
            ->assertInertia(fn (Assert $page) => $page->where('payout.saved.account_number', '••••••••3456'));
    });

    it('is the winner\'s alone', function () {
        $this->actingAs($this->entries[1]->user)->get(route('account.payouts.show', $this->payout))->assertNotFound();
        $this->put(route('account.payouts.update', $this->payout), ['method' => 'wise', 'details' => ['account_holder' => 'x', 'email' => 'x@example.com']])->assertNotFound();
    });

    it('lets finance move it along and emails the winner', function () {
        $finance = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();

        $this->actingAs($finance)->get(route('admin.payouts.index'))->assertOk()->assertSee('Entrant 0')->assertSee('USD 1,500');
        $this->put(route('admin.payouts.update', $this->payout), ['status' => 'processing'])->assertSessionHasErrors('status');

        $this->payout->forceFill(['method' => PayoutMethod::Wise, 'details' => ['account_holder' => 'Entrant 0', 'email' => 'e0@wise.test'], 'status' => PayoutStatus::DetailsReceived])->save();

        $this->get(route('admin.payouts.show', $this->payout))->assertOk()->assertSee('e0@wise.test');
        $this->assertDatabaseHas('activity_log', ['event' => 'details_viewed', 'subject_id' => $this->payout->id]);

        $this->put(route('admin.payouts.update', $this->payout), ['status' => 'paid'])->assertSessionHasErrors('reference');
        $this->put(route('admin.payouts.update', $this->payout), ['status' => 'paid', 'reference' => 'WISE-778812'])->assertSessionHas('status');

        expect($this->payout->fresh())->status->toBe(PayoutStatus::Paid)->paid_at->not->toBeNull();
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'payout.status' && $mail->hasTo($this->winner->email)
            && $mail->data['status'] === 'Paid' && $mail->data['reference'] === 'WISE-778812');

        // Paid: the winner can no longer change the details.
        $this->actingAs($this->winner)->put(route('account.payouts.update', $this->payout), ['method' => 'wise', 'details' => ['account_holder' => 'x', 'email' => 'new@wise.test']])
            ->assertSessionHasErrors('method');
    });

    it('shows payment details only to those who manage payouts', function () {
        $this->actingAs($this->manager)->get(route('admin.payouts.index'))->assertOk(); // payouts.view
        $this->get(route('admin.payouts.show', $this->payout))->assertForbidden();

        $support = User::factory()->withRole(Role::Support)->withTwoFactor()->create();
        $this->actingAs($support)->get(route('admin.payouts.index'))->assertForbidden();
    });
});
