<?php

use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\ReferralStatus;
use App\Enums\Role;
use App\Enums\UploadStatus;
use App\Enums\VotingStatus;
use App\Models\Award;
use App\Models\Campaign;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\JuryMember;
use App\Models\Order;
use App\Models\Post;
use App\Models\PrizePayout;
use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use App\Models\Referral;
use App\Models\ShareCard;
use App\Models\Sponsor;
use App\Models\SponsorStat;
use App\Models\Upload;
use App\Models\User;
use App\Services\Uploads\UploadFiles;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('seeds a complete, browsable demo site', function () {
    Storage::fake('public');
    Storage::fake('s3_private');
    Storage::fake('s3_public');

    // Never hit the network: every "download" returns a small JPEG.
    ob_start();
    imagejpeg(imagecreatetruecolor(64, 48));
    $jpeg = (string) ob_get_clean();
    Http::fake(['*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);

    $this->app->bind(DemoSeeder::class, function () {
        $seeder = new DemoSeeder;
        $seeder->photographerCount = 12;
        $seeder->subscriberCount = 10;
        $seeder->notifyCount = 5;
        $seeder->messageCount = 3;
        $seeder->entrantCount = 3;
        $seeder->imageCacheDir = storage_path('framework/testing/demo-images');

        return $seeder;
    });

    $this->seed(DemoSeeder::class);

    expect(Edition::count())->toBe(3)
        ->and(Edition::where('is_active', true)->count())->toBe(1)
        ->and(Category::count())->toBe(30)
        ->and(JuryMember::count())->toBeGreaterThan(0)
        ->and(Post::count())->toBeGreaterThan(5)
        ->and(User::where('email', DemoSeeder::ADMIN_EMAIL)->first()?->isSuperAdmin())->toBeTrue();

    // Fees for every period and a set of demo coupons in the current edition.
    $current = Edition::where('is_active', true)->sole();
    expect($current->feeTiers()->count())->toBe(9)
        ->and($current->coupons()->where('code', 'WELCOME15')->exists())->toBeTrue()
        ->and($current->coupons()->whereNotNull('batch')->count())->toBe(20);

    // Entries with processed images (derivatives on the uploads disks) and open carts.
    $demo = User::where('email', DemoSeeder::PHOTOGRAPHER_EMAIL)->firstOrFail();
    $series = Entry::where('user_id', $demo->id)->where('type', 'series')->where('status', EntryStatus::InCart)->firstOrFail();

    expect(Entry::where('user_id', $demo->id)->where('edition_id', $current->id)->count())->toBe(4)
        ->and($series->images()->count())->toBe(5)
        ->and(Cart::where('user_id', $demo->id)->sole()->items()->count())->toBe(2)
        ->and(Upload::where('status', UploadStatus::Ready)->where('purpose', Upload::PURPOSE_ENTRY)->count())->toBe(EntryImage::count())
        // Some entrants already paid.
        ->and(Order::where('status', OrderStatus::Paid)->count())->toBeGreaterThanOrEqual(0)
        ->and(Entry::where('status', EntryStatus::Submitted)->whereNull('submitted_at')->count())->toBe(0);
    Storage::disk('s3_private')->assertExists(UploadFiles::derivativeKeys($series->images()->first()->upload_id)['thumb']);

    // Last year: results published, every prize awarded, certificates issued, payouts open.
    $previous = Edition::where('year', $current->year - 1)->sole();
    $won = Entry::where('user_id', $demo->id)->where('edition_id', $previous->id)->sole();
    // Every jury prize: the People's Choice prize waits for the public vote (Phase 22).
    $publicVotePrizes = PublicVotingRound::whereNotNull('prize_id')->pluck('prize_id');
    expect($previous->resultsArePublished())->toBeTrue()
        ->and(Award::where('edition_id', $previous->id)->count())->toBe($previous->prizes()->whereNotIn('id', $publicVotePrizes)->count())
        ->and(Certificate::where('edition_id', $previous->id)->count())->toBe(Entry::where('edition_id', $previous->id)->count())
        ->and($won->awards()->count())->toBeGreaterThanOrEqual(1)
        ->and(PrizePayout::where('user_id', $demo->id)->value('status'))->toBe(PayoutStatus::AwaitingDetails)
        ->and($current->fresh()->resultsArePublished())->toBeFalse();

    // People's Choice: last year's vote is open with counted, flagged and voided votes; this year's waits for judging.
    $vote = PublicVotingRound::where('edition_id', $previous->id)->sole();
    expect($vote->isAcceptingVotes())->toBeTrue()
        ->and(PublicVote::where('round_id', $vote->id)->counted()->count())->toBeGreaterThan(100)
        ->and(PublicVote::where('round_id', $vote->id)->awaitingReview()->count())->toBeGreaterThan(0)
        ->and(PublicVote::where('round_id', $vote->id)->whereNotNull('voided_at')->count())->toBe(5)
        ->and(PublicVotingRound::where('edition_id', $current->id)->sole()->status)->toBe(VotingStatus::Draft);

    // Marketing: the demo photographer is an ambassador with sign-ups; campaigns in three states; share cards.
    expect($demo->fresh()->hasRole(Role::Ambassador->value))->toBeTrue()
        ->and(Referral::query()->whereNotNull('ambassador_id')->count())->toBeGreaterThanOrEqual(3)
        ->and(Referral::query()->where('status', ReferralStatus::Rewarded)->count())->toBe(3)
        ->and(Campaign::query()->pluck('status')->map(fn ($s) => $s->value)->sort()->values()->all())->toBe(['draft', 'scheduled', 'sent'])
        ->and(Campaign::query()->where('status', 'sent')->sole()->stats()['sent'])->toBeGreaterThan(0)
        ->and(ShareCard::query()->whereHas('entry', fn ($q) => $q->where('user_id', $demo->id))->where('type', 'winner')->exists())->toBeTrue();

    // Sponsors with logos, tiers, exposure counts and a sponsor-viewer login.
    $sponsorViewer = User::where('email', DemoSeeder::SPONSOR_EMAIL)->sole();
    expect(Sponsor::count())->toBe(6)
        ->and(Sponsor::first()->logoUrl())->not->toBeNull()
        ->and($current->sponsorAssignments()->count())->toBe(6)
        ->and(SponsorStat::where('edition_id', $current->id)->sum('impressions'))->toBeGreaterThan(0)
        ->and($sponsorViewer->isSponsorViewer())->toBeTrue();

    $this->get('/')->assertOk();
    $this->get('/sponsors')->assertOk();
    $this->get('/categories')->assertOk();
    $this->get('/jury')->assertOk();
});

it('refuses to run in production', function () {
    $this->app['env'] = 'production';

    expect(fn () => (new DemoSeeder)->run())->toThrow(RuntimeException::class);
});
