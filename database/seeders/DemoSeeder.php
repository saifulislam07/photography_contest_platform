<?php

namespace Database\Seeders;

use App\Actions\Editions\ActivateEdition;
use App\Actions\Editions\SaveEditionPhaseWindows;
use App\Actions\Judging\AdvanceRound;
use App\Actions\Judging\DeclareConflict;
use App\Actions\Judging\GenerateAssignments;
use App\Actions\Judging\TransitionRound;
use App\Actions\Marketing\SaveAmbassador;
use App\Actions\Moderation\ModerateEntry;
use App\Actions\Orders\Checkout;
use App\Actions\Orders\CompleteOrder;
use App\Actions\Pricing\GenerateCoupons;
use App\Actions\Results\AssignAward;
use App\Actions\Results\PublishResults;
use App\Actions\Verification\RequestVerification;
use App\Actions\Voting\MarkVotesReviewed;
use App\Actions\Voting\OpenVotingRound;
use App\Actions\Voting\VoidVotes;
use App\Data\EditionSettings;
use App\Enums\CampaignSegment;
use App\Enums\CampaignStatus;
use App\Enums\CategoryType;
use App\Enums\CertificateType;
use App\Enums\ColorMode;
use App\Enums\CouponAudience;
use App\Enums\CouponType;
use App\Enums\EditionPhase;
use App\Enums\EmailCategory;
use App\Enums\EmailStatus;
use App\Enums\EntryStatus;
use App\Enums\ModerationAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use App\Enums\PressRequestStatus;
use App\Enums\PricingModel;
use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Enums\ReferralStatus;
use App\Enums\ResultStage;
use App\Enums\Role;
use App\Enums\RoundStage;
use App\Enums\RoundStatus;
use App\Enums\ScoringMethod;
use App\Enums\TermsType;
use App\Enums\UploadStatus;
use App\Enums\VerificationItem;
use App\Enums\VerificationStatus;
use App\Enums\VotingPool;
use App\Jobs\BuildShowcase;
use App\Jobs\GenerateShareCards;
use App\Jobs\IssueCertificates;
use App\Mail\CampaignMail;
use App\Models\Ambassador;
use App\Models\Appeal;
use App\Models\Award;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\ContactMessage;
use App\Models\CookieConsent;
use App\Models\Coupon;
use App\Models\Edition;
use App\Models\EditionSponsor;
use App\Models\EmailLog;
use App\Models\EmailSuppression;
use App\Models\Entry;
use App\Models\EntryResult;
use App\Models\Faq;
use App\Models\GuardianConsent;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\JuryMember;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\Order;
use App\Models\Page;
use App\Models\Payment;
use App\Models\Post;
use App\Models\PressAsset;
use App\Models\PressRequest;
use App\Models\PrivacyRequest;
use App\Models\Prize;
use App\Models\PrizePayout;
use App\Models\Profile;
use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use App\Models\Referral;
use App\Models\ReminderSend;
use App\Models\RoundEntry;
use App\Models\Score;
use App\Models\Sponsor;
use App\Models\SponsorStat;
use App\Models\SponsorTier;
use App\Models\TermsVersion;
use App\Models\Upload;
use App\Models\UploadDuplicate;
use App\Models\User;
use App\Models\UserAttribution;
use App\Models\VerificationRequest;
use App\Services\Analytics\EditionSeason;
use App\Services\Analytics\StatsBuilder;
use App\Services\Entries\AgePolicy;
use App\Services\Entries\CartService;
use App\Services\Entries\EntryCodeGenerator;
use App\Services\Gallery\GalleryCache;
use App\Services\Marketing\PersonalCoupons;
use App\Services\Operations\SiteBanner;
use App\Services\StorageHealth;
use App\Services\TermsService;
use App\Services\Uploads\UploadFiles;
use App\Services\Voting\VoterFingerprint;
use App\Services\Voting\VoteScanner;
use App\Services\Voting\VoteTally;
use App\Settings\BrandingSettings;
use App\Settings\GeneralSettings;
use App\Settings\OperationsSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoImages;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as Files;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;
use Spatie\Activitylog\Support\ActivityLogStatus;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * A realistic, populated site for demos and design work:
 *
 *   php artisan migrate:fresh --seeder=DemoSeeder
 *
 * Photos are real (Lorem Picsum / Pravatar) and cached in storage/app/demo-images.
 * Later phases extend this seeder with entries, orders, judging and results.
 */
class DemoSeeder extends Seeder
{
    /** Printed at the end so people can log in. */
    public const ADMIN_EMAIL = 'admin@example.test';

    public const PHOTOGRAPHER_EMAIL = 'photographer@example.test';

    public const SPONSOR_EMAIL = 'sponsor@example.test';

    /** Base32 TOTP secret of the demo staff accounts (add it to an authenticator app). */
    public const DEMO_2FA_SECRET = 'JBSWY3DPEHPK3PXP';

    private DemoImages $images;

    /** Hand-picked Lorem Picsum photo per category (subject matches the category). */
    public const COVER_PHOTOS = [
        'Street' => 22, 'Nature & Wildlife' => 15, 'Landscape' => 29, 'Portrait' => 64, 'Documentary' => 45,
        'Architecture' => 193, 'Travel' => 164, 'Black & White' => 58, 'Photo Story' => 177, 'Youth' => 103,
    ];

    /** Pravatar portraits (adult, single person) by the gender of the generated name. */
    private const JURY_PORTRAITS = [
        'female' => [5, 9, 16, 23, 26, 27, 32, 36, 45, 47, 48, 49],
        'male' => [11, 12, 13, 17, 51, 53, 56, 59, 63, 68, 69, 70],
    ];

    /** Home page hero photo. */
    public const HERO_PHOTO = 110;

    /** @var list<array{0: string, 1: CategoryType, 2: ColorMode, 3: bool, 4: string}> name, type, colour, youth, blurb */
    private const CATEGORIES = [
        ['Street', CategoryType::Single, ColorMode::Any, false, 'Unposed moments of public life — the decisive instant on a crowded pavement, a gesture, a shadow, a joke the city tells only once.'],
        ['Nature & Wildlife', CategoryType::Single, ColorMode::Any, false, 'Animals in their habitat and the natural world at every scale, photographed ethically and without disturbance.'],
        ['Landscape', CategoryType::Single, ColorMode::Any, false, 'Mountains, coasts, deltas and the quiet land in between — light, weather and place at their most expressive.'],
        ['Portrait', CategoryType::Single, ColorMode::Any, false, 'People seen with empathy: formal or candid, studio or street, a single frame that tells who someone is.'],
        ['Documentary', CategoryType::Series, ColorMode::Any, false, 'A story told in 4 to 8 images: an issue, a community or a moment in history, told with honesty and depth.'],
        ['Architecture', CategoryType::Single, ColorMode::Any, false, 'Buildings, interiors and urban form — lines, rhythm and the way people shape and inhabit space.'],
        ['Travel', CategoryType::Single, ColorMode::Any, false, 'The feeling of a place and its people — culture, festivals, food and everyday life far from home.'],
        ['Black & White', CategoryType::Single, ColorMode::Monochrome, false, 'Any subject, in monochrome only. Tone, texture and contrast carry the picture.'],
        ['Photo Story', CategoryType::Series, ColorMode::Any, false, 'Personal projects told in sequence: 4 to 8 images with a short statement.'],
        ['Youth', CategoryType::Single, ColorMode::Any, true, 'For photographers aged 13 to 19 — any subject, any camera, including phones.'],
    ];

    /** Data volumes; the smoke test lowers them. */
    public int $photographerCount = 500;

    public int $subscriberCount = 1200;

    public int $notifyCount = 300;

    public int $messageCount = 40;

    /** Where downloaded photos are cached (default storage/app/demo-images). */
    public ?string $imageCacheDir = null;

    /** Photographers (besides the demo photographer) who get demo entries. */
    public int $entrantCount = 40;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The DemoSeeder must never run in production.');
        }

        app(ActivityLogStatus::class)->disable();
        // Run queued work (invoice PDFs) right away, and never send real emails from demo data.
        config(['queue.default' => 'sync']);
        Mail::fake();
        // Generate image conversions now instead of queueing them.
        config(['media-library.queue_conversions_by_default' => false]);

        $this->images = new DemoImages($this->imageCacheDir);
        $this->call([RolesAndPermissionsSeeder::class, CmsPagesSeeder::class, EmailTemplateSeeder::class]);

        $this->command->info('Settings…');
        $this->settings();

        $this->command->info('Editions, categories, prizes and jury (downloads photos on first run)…');
        $year = (int) now()->format('Y');
        $current = $this->edition($year + 1, 'current');
        $previous = $this->edition($year, 'previous');
        $this->edition($year - 1, 'archived');
        app(ActivateEdition::class)->handle($current);

        $this->command->info('Accounts and photographers…');
        $this->staff();
        // Your own logins from credentials.txt, next to the demo accounts.
        $this->call(LocalAccountsSeeder::class);
        $this->photographers($this->photographerCount);

        $this->command->info('Entries and carts (demo photos into the uploads disk)…');
        $this->entries($current);

        $this->command->info('Content…');
        $this->pages();
        $this->posts();
        $this->faqs();
        $this->terms();
        $this->audience();

        $this->command->info('Email history…');
        $this->emailHistory();

        $this->command->info('Moderation, duplicates and a blocked account…');
        $this->operations($current);

        $this->command->info('Privacy requests and consents…');
        $this->privacy($current);

        $this->command->info('Sponsors, tiers and exposure statistics…');
        $this->sponsors($current, $previous);

        $this->command->info('Judges, rounds and assignments…');
        $this->judging($current);

        $this->command->info('Results, verification and appeals…');
        $this->verificationAndAppeals($current);

        $this->command->info('Last year: published results, awards, certificates and prize payouts…');
        $this->publishedResults($previous);
        $this->resultsInProgress($current);

        $this->command->info('Operations: site banner…');
        $this->siteBanner($current);

        $this->command->info('Winners gallery and press area…');
        $this->galleryAndPress($previous);

        $this->command->info('People\'s Choice public votes…');
        $this->peoplesChoice($previous, $current);

        $this->command->info('Marketing: ambassador, referrals, campaigns and share cards…');
        $this->marketing($current, $previous);

        $this->command->info('Analytics: payment history, first-visit sources, visitors and aggregates…');
        $this->analytics($current, $previous);

        app(ActivityLogStatus::class)->enable();

        $this->command->newLine();
        $this->command->table(['Login', 'Password', 'Notes'], [
            [self::ADMIN_EMAIL, 'password', '2FA secret '.self::DEMO_2FA_SECRET.' (add to an authenticator app)'],
            [self::PHOTOGRAPHER_EMAIL, 'password', 'photographer, no 2FA'],
            [self::SPONSOR_EMAIL, 'password', 'sponsor viewer (Lumen Optics report at /sponsor)'],
        ]);
    }

    /**
     * Phase 20: the site-wide banner (Admin → Operations) as staff would use it in season.
     */
    /**
     * Phase 21: last year's gallery images, one winner who hides their name, the press kit
     * and journalists' access requests in every state.
     */
    private function galleryAndPress(Edition $previous): void
    {
        if (! $previous->resultsArePublished()) {
            return;
        }

        // A winner who chose not to be named publicly (never the demo photographer).
        $hidden = Award::query()->where('edition_id', $previous->id)->with('entry.user')->get()
            ->map(fn (Award $award) => $award->entry->user)
            ->first(fn (User $user) => $user->email !== self::PHOTOGRAPHER_EMAIL);
        $hidden?->profileOrCreate()->forceFill(['show_in_gallery' => false])->save();

        // Gallery images (the publish listener made them already; this also applies the profile change).
        BuildShowcase::dispatchSync($previous);

        // Press kit files on the private disk, with public previews for images.
        $disk = Storage::disk(PressAsset::DISK);
        $images = app(ImageManager::class);
        $year = $previous->year;

        $logo = $images->createImage(1600, 800)->fill('#111111');
        $logo->text(config('app.name'), 800, 360, fn ($font) => $font->filename(resource_path('fonts/DejaVuSerif.ttf'))->size(84)->color('#ffffff')->align('center', 'center'));
        $logo->text('INTERNATIONAL PHOTOGRAPHY AWARDS', 800, 470, fn ($font) => $font->filename(resource_path('fonts/DejaVuSans-Bold.ttf'))->size(30)->color('#c8102e')->align('center', 'center'));

        $files = [
            ['Logo pack', 'The awards logo for print and screen, light and dark versions.', 'PNG', 'press-kit/demo-logo.png', 'awards-logo.png', 'image/png',
                (string) $logo->encode(new PngEncoder), '© International Photography Awards', 'Use unaltered, with enough clear space around it.'],
            ['Fact sheet '.$year, 'Dates, categories, prize money, jury and entry numbers in one page.', 'PDF', 'press-kit/demo-fact-sheet.pdf', "fact-sheet-{$year}.pdf", 'application/pdf',
                Pdf::loadHTML("<h1>{$previous->name}</h1><p>Fact sheet for the media.</p><ul><li>Categories: {$previous->categories()->count()}</li><li>Award winners: {$previous->awards()->count()}</li></ul>")->output(), null, null],
            ['Exhibition poster', 'Poster of the winners exhibition (A2, 300 dpi).', 'JPG', 'press-kit/demo-poster.jpg', "winners-exhibition-{$year}.jpg", 'image/jpeg',
                (string) file_get_contents($this->images->photo('press-poster', 1600, 2263)), '© International Photography Awards', 'Editorial use in coverage of the exhibition.'],
        ];

        foreach ($files as $i => [$title, $description, $type, $path, $name, $mime, $bytes, $credit, $license]) {
            $disk->put($path, $bytes);
            $asset = new PressAsset(['edition_id' => $previous->id, 'title' => $title, 'description' => $description, 'credit_line' => $credit, 'license_note' => $license, 'sort_order' => $i, 'is_published' => true]);
            $asset->forceFill(['disk' => PressAsset::DISK, 'path' => $path, 'original_name' => $name, 'mime' => $mime, 'size' => strlen($bytes)]);

            if (str_starts_with($mime, 'image/')) {
                $asset->preview_path = 'press-previews/'.Str::slug($title).'.webp';
                Storage::disk('public')->put($asset->preview_path, (string) $images->decodeBinary($bytes)->scaleDown(640, 640)->encode(new WebpEncoder(quality: 78)));
            }

            $asset->save();
        }

        // Journalists asking for access: one waiting, one approved, one declined.
        $admin = User::query()->where('email', self::ADMIN_EMAIL)->first();
        $requests = [
            ['Maya Lin', 'The Daily Frame', 'maya@dailyframe.example', 'https://dailyframe.example', 'Feature on this year’s winners for our weekend edition.', PressRequestStatus::Pending, null, 0],
            ['Arjun Mehta', 'Lens Culture Weekly', 'arjun@lensweekly.example', 'https://lensweekly.example', 'Interview with the overall winner.', PressRequestStatus::Approved, 20, 7],
            ['Sam Carter', 'Personal blog', 'sam@example.test', null, 'I would like the images for my blog.', PressRequestStatus::Rejected, null, 0],
        ];

        foreach ($requests as $i => [$name, $outlet, $email, $website, $message, $status, $days, $downloads]) {
            $press = PressRequest::query()->create(['name' => $name, 'outlet' => $outlet, 'email' => $email, 'website' => $website, 'message' => $message, 'ip' => '203.0.113.'.(10 + $i)]);
            $press->forceFill([
                'status' => $status,
                'decided_by' => $status === PressRequestStatus::Pending ? null : $admin?->id,
                'decided_at' => $status === PressRequestStatus::Pending ? null : now()->subDays(2),
                'decision_note' => $status === PressRequestStatus::Rejected ? 'We can only give access to accredited media.' : null,
                'access_expires_at' => $days ? now()->addDays($days) : null,
                'downloads_count' => $downloads,
                'last_download_at' => $downloads > 0 ? now()->subDay() : null,
                'created_at' => now()->subDays(3 + $i),
            ])->save();
        }

        app(GalleryCache::class)->flush();
    }

    /**
     * Phase 22: last year's People's Choice vote running on the finalists — a few hundred
     * confirmed votes, unconfirmed ones, a scripted cluster flagged for review, a network
     * cluster staff kept and votes they voided — plus this year's draft vote, which cannot
     * open while judging runs.
     */
    private function peoplesChoice(Edition $previous, Edition $current): void
    {
        $admin = User::query()->where('email', self::ADMIN_EMAIL)->first();

        if ($admin === null || ! $previous->resultsArePublished()) {
            return;
        }

        $prize = $previous->prizes()->create([
            'category_id' => null, 'title' => ['en' => "People's Choice Award"], 'rank' => 10, 'cash_amount' => 50000,
            'currency' => $previous->default_currency, 'description' => ['en' => '<p>Chosen by the public in an open vote on the finalists.</p>'], 'sort_order' => 200,
        ]);

        $round = new PublicVotingRound([
            'name' => ['en' => "People's Choice {$previous->year}"],
            'description' => ['en' => 'The jury has spoken — now it is your turn. Choose your favourite finalist in each category; the photograph with the most votes wins the People’s Choice Award.'],
            'pool' => VotingPool::Finalists,
            'opens_at' => now()->subDays(12)->startOfHour(),
            'closes_at' => now()->addDays(9)->setTime(23, 59),
            'votes_per_voter' => 1,
            'show_live_counts' => true,
            'prize_id' => $prize->id,
        ]);
        $round->edition_id = $previous->id;
        $round->save();
        app(OpenVotingRound::class)->handle($round, $admin);

        $fingerprint = app(VoterFingerprint::class);
        $pool = $round->poolEntries()->get()->groupBy('category_id');
        $faker = fake();
        $agents = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
            'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Mobile Safari/537.36',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:131.0) Gecko/20100101 Firefox/131.0',
            'Mozilla/5.0 (Linux; Android 14; SM-S921B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0 Mobile Safari/537.36',
        ];
        $domains = ['gmail.com', 'gmail.com', 'gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com', 'proton.me', 'live.com', 'gmx.de'];
        $rows = [];
        $voter = 0;
        $vote = function (int $entryId, int $categoryId, string $email, string $ip, ?string $agent, ?CarbonImmutable $confirmedAt, CarbonImmutable $requestedAt) use ($round, $fingerprint, &$rows) {
            $rows[] = [
                'round_id' => $round->id, 'entry_id' => $entryId, 'category_id' => $categoryId,
                'email_hash' => $fingerprint->email($round, $email), 'email_domain' => $fingerprint->domain($email),
                'ip_hash' => $fingerprint->ip($round, $ip), 'subnet_hash' => $fingerprint->subnet($round, $ip),
                'user_agent_hash' => $fingerprint->userAgent($round, $agent), 'confirm_ip_hash' => $confirmedAt ? $fingerprint->ip($round, $ip) : null,
                'token_hash' => $confirmedAt ? null : hash('sha256', Str::random(48)), 'token_expires_at' => $requestedAt->addDay(),
                'confirmed_at' => $confirmedAt, 'slot' => $confirmedAt ? 1 : null, 'created_at' => $requestedAt, 'updated_at' => $confirmedAt ?? $requestedAt,
            ];
        };

        // Ordinary voters: favourites per category (a few entries draw most votes), 1–3 categories each.
        $weights = $pool->map(fn ($entries) => $entries->mapWithKeys(fn ($p, $i) => [$p->entry_id => max(1, 12 - $i * 3 + random_int(0, 4))]));
        foreach (range(1, 260) as $i) {
            $email = Str::lower($faker->unique()->userName()).'@'.$domains[array_rand($domains)];
            $ip = random_int(11, 223).'.'.random_int(0, 255).'.'.random_int(0, 255).'.'.random_int(1, 254);
            $agent = $agents[array_rand($agents)];
            $at = CarbonImmutable::now()->subMinutes(random_int(30, 12 * 24 * 60));

            foreach ($pool->keys()->shuffle()->take(random_int(1, min(3, $pool->count()))) as $categoryId) {
                $entryId = $this->weightedPick($weights[$categoryId]->all());
                $vote($entryId, (int) $categoryId, $email, $ip, $agent, $at->addMinutes(random_int(1, 90)), $at);
            }
            $voter++;
        }

        // Waiting for confirmation (not counted).
        foreach (range(1, 24) as $i) {
            $categoryId = (int) $pool->keys()->random();
            $at = CarbonImmutable::now()->subHours(random_int(1, 20));
            $vote($this->weightedPick($weights[$categoryId]->all()), $categoryId, "pending{$i}@".$domains[array_rand($domains)], '100.64.'.random_int(0, 255).'.'.random_int(1, 254), $agents[array_rand($agents)], null, $at);
        }

        // A scripted cluster: 14 "voters" on one IP, one entry, within six minutes.
        $target = $pool->first()->last();
        $start = CarbonImmutable::now()->subDays(2)->setTime(3, 12);
        foreach (range(1, 14) as $i) {
            $vote($target->entry_id, $target->category_id, "promo.votes{$i}@outlook.com", '185.220.101.47', 'python-requests/2.32.3', $start->addSeconds($i * 23), $start);
        }

        // A university network: 16 students over an afternoon — flagged, then kept by staff.
        $campus = $pool->last();
        $afternoon = CarbonImmutable::now()->subDays(5)->setTime(13, 0);
        foreach (range(1, 16) as $i) {
            $pick = $campus->random();
            $vote($pick->entry_id, $pick->category_id, "student{$i}@uni.example.edu", '103.4.145.'.random_int(2, 250), $agents[array_rand($agents)], $afternoon->addMinutes($i * 13), $afternoon);
        }

        // Requests without any browser signature — voided by staff.
        foreach (range(1, 5) as $i) {
            $pick = $pool->random()->first();
            $vote($pick->entry_id, $pick->category_id, "noua{$i}@gmail.com", '45.133.1.'.(10 + $i), null, CarbonImmutable::now()->subDays(8)->addMinutes($i * 3), CarbonImmutable::now()->subDays(8));
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            PublicVote::query()->insert($chunk);
        }

        app(VoteTally::class)->recount($round);
        app(VoteScanner::class)->scan($round);

        $campusVotes = PublicVote::query()->where('round_id', $round->id)->where('email_domain', 'uni.example.edu')->pluck('id')->all();
        app(MarkVotesReviewed::class)->handle($round, $campusVotes, $admin);
        $scripted = PublicVote::query()->where('round_id', $round->id)->whereNull('user_agent_hash')->pluck('id')->all();
        app(VoidVotes::class)->handle($round, $scripted, 'Scripted requests: no browser signature, five votes in fifteen minutes.', $admin);

        // This year: a draft vote on the shortlist, blocked until judging is finalized.
        $draft = new PublicVotingRound([
            'name' => ['en' => "People's Choice {$current->year}"],
            'pool' => VotingPool::Shortlisted,
            'opens_at' => null,
            'closes_at' => now()->addMonths(3),
            'votes_per_voter' => 1,
        ]);
        $draft->edition_id = $current->id;
        $draft->save();

        $this->command->info("  People's Choice: {$voter} voters, ".PublicVote::query()->counted()->count().' counted votes, '.PublicVote::query()->awaitingReview()->count().' flagged for review.');
    }

    /**
     * Phase 23: a believable analytics history — this year's payments spread over the early
     * bird, last year's entrants paying through their season (with the usual deadline rush),
     * first-visit sources for most accounts, two years of daily visitors — then the aggregates.
     */
    private function analytics(Edition $current, Edition $previous): void
    {
        $season = app(EditionSeason::class);
        $faker = fake();

        // This year: orders were paid on the seed day; spread them over the season so far.
        $start = $season->startsAt($current->load('phaseWindows'));
        $days = max(1, (int) $start->diffInDays(now()));
        Order::query()->where('edition_id', $current->id)->whereNotNull('paid_at')->get()->each(function (Order $order) use ($days) {
            $paidAt = now()->subMinutes((int) (($days * 1440) * (random_int(0, 1000) / 1000) ** 1.6));
            $order->forceFill(['paid_at' => $paidAt, 'created_at' => $paidAt->copy()->subMinutes(5)])->save();
            Entry::query()->whereIn('id', $order->items()->pluck('entry_id'))->update(['created_at' => $paidAt->copy()->subHours(random_int(1, 72))]);
        });

        // Last year: one order per entrant for their entries, most of them in the last weeks before the deadline.
        $deadline = $season->deadline($previous->load('phaseWindows')) ?? now()->subDays(170);
        $opened = $season->startsAt($previous);
        $span = max(1, (int) $opened->diffInMinutes($deadline));
        Entry::query()->where('edition_id', $previous->id)->where('status', EntryStatus::Submitted)->with('user')->get()
            ->groupBy('user_id')
            ->each(function ($entries) use ($previous, $deadline, $span, $faker) {
                $paidAt = $deadline->subMinutes((int) ($span * (random_int(0, 1000) / 1000) ** 3));
                $order = Order::query()->forceCreate([
                    'number' => 'PC'.Str::upper(Str::random(8)), 'user_id' => $entries->first()->user_id, 'edition_id' => $previous->id,
                    'currency' => $faker->randomElement(['USD', 'USD', 'BDT']), 'subtotal' => 0, 'discount' => 0, 'total' => 0,
                    'status' => OrderStatus::Paid, 'price_snapshot' => [], 'paid_at' => $paidAt, 'created_at' => $paidAt, 'updated_at' => $paidAt,
                ]);
                $fee = $order->currency === 'BDT' ? 150000 : 1500;
                $entries->each(fn (Entry $entry) => $order->items()->create(['entry_id' => $entry->id, 'amount' => $fee]));
                $order->forceFill(['subtotal' => $fee * $entries->count(), 'total' => $fee * $entries->count()])->save();
                Payment::query()->forceCreate(['order_id' => $order->id, 'gateway' => $order->currency === 'BDT' ? 'sslcommerz' : 'stripe',
                    'gateway_transaction_id' => $order->number.'-HIST', 'amount' => $order->total, 'currency' => $order->currency, 'status' => PaymentStatus::Succeeded]);
            });

        // Where accounts came from (first visit, as if they had accepted analytics cookies).
        $sources = [
            ['instagram', 'social', 'finalists-reel', 'instagram.com'], ['instagram', 'social', null, 'instagram.com'],
            ['facebook', 'social', 'early-bird', 'facebook.com'], ['google', 'organic', null, 'google.com'], ['google', 'organic', null, 'google.com'],
            ['newsletter', 'email', 'entries-open', null], ['direct', '(none)', null, null], ['direct', '(none)', null, null],
            ['lensculture.com', 'referral', null, 'lensculture.com'], ['photoclub-dhaka', 'partner', 'club-2027', null],
        ];
        $rows = User::query()->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', Role::values([...Role::staff(), Role::SponsorViewer])))
            ->inRandomOrder()->get(['id', 'created_at'])
            ->filter(fn () => random_int(1, 10) <= 7) // the rest declined analytics cookies
            ->map(function (User $user) use ($sources) {
                [$source, $medium, $campaign, $referrer] = $sources[array_rand($sources)];

                return ['user_id' => $user->id, 'source' => $source, 'medium' => $medium, 'campaign' => $campaign, 'term' => null, 'content' => null,
                    'referrer_host' => $referrer, 'landing_path' => $campaign ? '/categories' : '/', 'first_seen_at' => $user->created_at,
                    'created_at' => $user->created_at, 'updated_at' => $user->created_at];
            });
        foreach ($rows->chunk(500) as $chunk) {
            UserAttribution::query()->insert($chunk->values()->all());
        }

        // Two years of daily visitors: weekly rhythm, busier in each season and near the deadlines.
        $visits = [];
        $deadlines = [$deadline, $season->deadline($current) ?? now()->addDays(100)];
        for ($day = CarbonImmutable::now()->subDays(720)->startOfDay(); $day->lessThanOrEqualTo(now()); $day = $day->addDay()) {
            $base = 140 + 40 * sin($day->dayOfYear / 58);
            $rush = collect($deadlines)->map(fn ($d) => max(0, 30 - abs($day->diffInDays($d, false))) * 22)->max();
            $visits[] = ['date' => $day->toDateString(), 'visitors' => (int) max(20, ($base + $rush) * ($day->isWeekend() ? 0.8 : 1) * random_int(85, 115) / 100)];
        }
        foreach (array_chunk($visits, 500) as $chunk) {
            DB::table('daily_visitors')->insert($chunk);
        }

        $builder = app(StatsBuilder::class);
        Edition::query()->orderBy('year')->get()->each(fn (Edition $edition) => $builder->build($edition));
    }

    /**
     * Phase 24: the demo photographer as an ambassador with a page and sign-ups, a friend's
     * referrals in every state, newsletter campaigns (sent with delivery logs, scheduled,
     * draft) and share cards for the demo photographer's entries.
     */
    private function marketing(Edition $current, Edition $previous): void
    {
        $admin = User::query()->where('email', self::ADMIN_EMAIL)->first();
        $demo = User::query()->where('email', self::PHOTOGRAPHER_EMAIL)->first();

        if ($admin === null || $demo === null) {
            return;
        }

        $coupons = app(PersonalCoupons::class);
        $people = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::Photographer->value))
            ->whereNotIn('id', [$demo->id])->whereDoesntHave('referral')->inRandomOrder()->limit(30)->get();

        // The demo photographer is an ambassador with a portrait, a quote and 10% for sign-ups.
        $ambassador = app(SaveAmbassador::class)->handle($demo, null, [
            'code' => 'ayesha-dhaka',
            'headline' => 'Show the world your street — enter the 2027 awards with me',
            'quote' => 'I won with a photograph I almost didn’t send. Enter the one you’re unsure about.',
            'discount_percent' => 10,
            'is_active' => true,
        ], new UploadedFile($this->images->portrait(7), 'ayesha.jpg', 'image/jpeg', null, true), $admin);

        $refer = function (User $referrer, User $new, ?Ambassador $page, ReferralStatus $status, ?string $reason = null, int $daysAgo = 10) use ($coupons, $current) {
            $referral = Referral::query()->create([
                'referrer_id' => $referrer->id, 'referred_id' => $new->id, 'ambassador_id' => $page?->id, 'edition_id' => $current->id,
                'status' => $status, 'blocked_reason' => $reason,
                'paid_at' => in_array($status, [ReferralStatus::Paid, ReferralStatus::Rewarded], true) ? now()->subDays(max(1, $daysAgo - 3)) : null,
                'created_at' => now()->subDays($daysAgo),
            ]);

            if ($status !== ReferralStatus::Blocked) {
                $referral->update(['discount_coupon_id' => $coupons->create($new, $current, 10, 'WELCOME', 'Referral welcome discount')->id]);
            }
            if ($status === ReferralStatus::Rewarded) {
                $referral->update(['reward_coupon_id' => $coupons->create($referrer, $current, 20, 'THANKS', 'Referral reward')->id, 'rewarded_at' => now()->subDays(max(1, $daysAgo - 3))]);
            }
        };

        // A photographer who invites friends: rewards, a pending sign-up and two refused self-referrals.
        $friend = $people->first();
        if ($friend !== null) {
            foreach ($people->slice(1, 7)->values() as $i => $person) {
                $status = match ($i) {
                    0, 1, 2 => ReferralStatus::Rewarded,
                    5, 6 => ReferralStatus::Blocked,
                    default => ReferralStatus::Pending,
                };
                $refer($friend, $person, null, $status, $status === ReferralStatus::Blocked ? ($i === 5 ? 'same_ip' : 'same_payment') : null, 4 + $i * 3);
            }
            $friend->referralCode();
        }

        // Sign-ups through the ambassador page, a third of them already paying.
        foreach ($people->slice(8, 14)->values() as $i => $person) {
            $refer($demo, $person, $ambassador, $i % 3 === 0 ? ReferralStatus::Paid : ReferralStatus::Pending, null, 2 + $i * 2);
        }
        $demo->referralCode();

        // Campaigns: one sent (with its delivery log), one scheduled, one draft.
        $sent = new Campaign([
            'name' => 'Entries open — subscribers',
            'subject' => '{{site_name}} 2027 is open for entries',
            'body' => "# Hello {{name}}\n\nThe 2027 awards are open. Early-bird prices last until the end of the month — ten categories, USD 35,000 in prizes and a jury of eight.\n\n[button url=\"{{site_url}}\"]See the categories[/button]\n\nGood light,\nThe {{site_name}} team",
            'segment' => CampaignSegment::Subscribers,
        ]);
        $sent->forceFill(['created_by' => $admin->id, 'status' => CampaignStatus::Sent, 'started_at' => now()->subDays(12), 'finished_at' => now()->subDays(12), 'created_at' => now()->subDays(13)])->save();

        $readers = NewsletterSubscriber::query()->active()->pluck('email');
        $logs = $readers->map(fn (string $email, int $i) => [
            'email' => $email, 'template_key' => CampaignMail::TEMPLATE, 'campaign_id' => $sent->id, 'category' => EmailCategory::Marketing->value,
            'subject' => 'International Photography Awards 2027 is open for entries',
            'status' => match (true) {
                $i % 29 === 7 => EmailStatus::Bounced->value, $i % 31 === 3 => EmailStatus::Suppressed->value, default => EmailStatus::Sent->value
            },
            'sent_at' => now()->subDays(12), 'created_at' => now()->subDays(12), 'updated_at' => now()->subDays(12),
        ]);
        foreach ($logs->chunk(500) as $chunk) {
            EmailLog::query()->insert($chunk->values()->all());
        }
        $sent->forceFill(['recipients' => $readers->count(), 'unsubscribes' => min(4, $readers->count())])->save();

        $scheduled = new Campaign([
            'name' => 'Early bird ends — last year’s entrants',
            'subject' => 'We missed you, {{name}} — early-bird prices end soon',
            'body' => "# Your camera, our 2027 awards\n\nYou entered last year. This year's early-bird prices end on Friday — enter now and save 30%.\n\n[button url=\"{{site_url}}\"]Enter the 2027 awards[/button]",
            'segment' => CampaignSegment::LapsedEntrants,
            'scheduled_at' => now()->addDays(2)->setTime(9, 0),
        ]);
        $scheduled->forceFill(['created_by' => $admin->id, 'status' => CampaignStatus::Scheduled])->save();

        $draft = new Campaign([
            'name' => 'Cart reminder — Bangladesh & India',
            'subject' => 'Your entries are waiting in your cart',
            'body' => "# Almost there, {{name}}\n\nYour photographs are in your cart. Pay before the deadline so the jury sees them.\n\n[button url=\"{{site_url}}/account/cart\"]Go to your cart[/button]",
            'segment' => CampaignSegment::Country,
            'segment_options' => ['countries' => ['BD', 'IN']],
        ]);
        $draft->forceFill(['created_by' => $admin->id])->save();

        // Share cards for the demo photographer: "I entered" now, last year's winner card too.
        Entry::query()->where('user_id', $demo->id)->where('status', EntryStatus::Submitted)->get()
            ->each(fn (Entry $entry) => GenerateShareCards::dispatchSync($entry));
    }

    /**
     * @param  array<int, int>  $weights  id => weight
     */
    private function weightedPick(array $weights): int
    {
        $roll = random_int(1, max(1, array_sum($weights)));

        foreach ($weights as $id => $weight) {
            if (($roll -= $weight) <= 0) {
                return (int) $id;
            }
        }

        return (int) array_key_first($weights);
    }

    private function siteBanner(Edition $current): void
    {
        $operations = app(OperationsSettings::class);
        $operations->paused_gateways = [];
        $operations->banner_enabled = true;
        $operations->banner_level = 'info';
        $operations->banner_message = "Entries for the {$current->year} awards are open — enter before the fee goes up.";
        $operations->banner_link_url = route('fees', absolute: false);
        $operations->banner_link_label = 'Fees & deadlines';
        $operations->banner_ends_at = null;
        $operations->save();

        app(SiteBanner::class)->forget();
    }

    private function settings(): void
    {
        $general = app(GeneralSettings::class);
        $general->site_name = 'International Photography Awards';
        $general->tagline = 'Celebrating the world’s most compelling photography';
        $general->support_email = 'support@example.test';
        $general->press_email = 'press@example.test';
        $general->social_links = [
            'instagram' => 'https://instagram.com/example',
            'facebook' => 'https://facebook.com/example',
            'youtube' => 'https://youtube.com/@example',
        ];
        $general->save();

        $branding = app(BrandingSettings::class);
        $branding->primary_color = '#B3261E';
        $branding->primary_dark_color = '#8C1D18';
        $branding->ink_color = '#1A1A1A';
        // Simple "IPA" mark; set as logo and favicon (square, so it fits the public header and the admin sidebar).
        $branding->logo = Storage::disk('public')->putFileAs('branding', new File(__DIR__.'/Support/ipa-logo.svg'), 'ipa-logo.svg') ?: null;
        $branding->favicon = $branding->logo;
        $branding->hero_image =Storage::disk('public')->putFileAs('branding', new File($this->images->photoById(self::HERO_PHOTO, 2400, 1600)), 'demo-hero.jpg') ?: null;
        $branding->save();
    }

    /**
     * @param  'current'|'previous'|'archived'  $kind
     */
    private function edition(int $year, string $kind): Edition
    {
        $edition = Edition::create([
            'name' => "International Photography Awards {$year}",
            'year' => $year,
            'timezone' => 'Asia/Dhaka',
            'default_currency' => 'USD',
            'settings' => ['entries_editable_after_submission' => true, 'minimum_age' => 13, 'participation_certificates' => true],
        ]);

        // Timelines relative to today, so the demo always shows the same phases.
        $now = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $offsets = match ($kind) {
            // Currently in early bird.
            'current' => ['announced' => -60, 'early_bird' => -20, 'regular' => 25, 'late' => 70, 'closed' => 100, 'judging' => 105, 'results' => 160, 'archived' => 400],
            // Results published a month ago.
            'previous' => ['announced' => -330, 'early_bird' => -300, 'regular' => -250, 'late' => -200, 'closed' => -170, 'judging' => -165, 'results' => -30, 'archived' => 200],
            'archived' => ['announced' => -700, 'early_bird' => -670, 'regular' => -620, 'late' => -570, 'closed' => -540, 'judging' => -535, 'results' => -400, 'archived' => -200],
        };
        app(SaveEditionPhaseWindows::class)->handle($edition, array_map(
            fn (int $days) => $now->addDays($days)->format('Y-m-d H:i'),
            $offsets,
        ));

        $this->categoriesAndPrizes($edition);
        $this->feeTiers($edition);
        $this->jury($edition, $kind === 'current' ? 8 : 6, $year);

        if ($kind === 'current') {
            $this->coupons($edition);
        }

        return $edition->refresh();
    }

    private function categoriesAndPrizes(Edition $edition): void
    {
        foreach (self::CATEGORIES as $order => [$name, $type, $colour, $youth, $blurb]) {
            $isSeries = $type === CategoryType::Series;
            $category = new Category([
                'name' => ['en' => $name],
                'type' => $type,
                'description' => ['en' => "<p>{$blurb}</p>"],
                'rules' => ['en' => $this->categoryRules($type, $colour, $youth)],
                'max_entries_per_user' => $isSeries ? 2 : 6,
                'series_min_images' => $isSeries ? 4 : null,
                'series_max_images' => $isSeries ? 8 : null,
                'allowed_mimes' => ['image/jpeg'],
                'min_long_edge_px' => $youth ? 1600 : 2400,
                'max_long_edge_px' => null,
                'max_file_mb' => 60,
                'color_mode' => $colour,
                'allows_ai_assisted' => false,
                'is_youth' => $youth,
                'sort_order' => $order + 1,
                'is_active' => true,
            ]);
            $category->edition_id = $edition->id;
            $category->save();

            $category->addMedia($this->images->photoById(self::COVER_PHOTOS[$name]))
                ->preservingOriginal()
                ->toMediaCollection(Category::COVER);

            foreach ([[1, 'First Place', 100_000], [2, 'Second Place', 50_000], [3, 'Third Place', 25_000]] as [$rank, $title, $cash]) {
                $prize = new Prize(['category_id' => $category->id, 'title' => ['en' => "{$name} — {$title}"], 'rank' => $rank, 'cash_amount' => $cash, 'currency' => 'USD']);
                $prize->edition_id = $edition->id;
                $prize->save();
            }
        }

        foreach ([
            [1, 'Photographer of the Year', 1_000_000, '<p>The overall winner, chosen from all category winners, receives the grand prize, a trophy and a solo exhibition.</p>'],
            [2, 'Series of the Year', 500_000, '<p>For the strongest story told across several images, from the Documentary and Photo Story categories.</p>'],
            [3, 'Emerging Talent Award', 250_000, '<p>For a photographer under 30 whose work shows exceptional promise.</p>'],
        ] as [$rank, $title, $cash, $description]) {
            $prize = new Prize(['title' => ['en' => $title], 'rank' => $rank, 'cash_amount' => $cash, 'currency' => 'USD', 'description' => ['en' => $description]]);
            $prize->edition_id = $edition->id;
            $prize->save();
        }
    }

    /**
     * Fees in minor units: first entry + additional entries per category, rising
     * each period; the series categories cost a flat fee per series.
     */
    private function feeTiers(Edition $edition): void
    {
        $periods = [
            EditionPhase::EarlyBird->value => [2500, 1500, 150000, 80000, 3500, 200000],
            EditionPhase::Regular->value => [3000, 2000, 200000, 100000, 4500, 250000],
            EditionPhase::Late->value => [4000, 2500, 250000, 120000, 5500, 300000],
        ];
        $series = $edition->categories()->where('type', CategoryType::Series)->pluck('id');

        foreach ($periods as $phase => [$usdFirst, $usdMore, $bdtFirst, $bdtMore, $usdSeries, $bdtSeries]) {
            $edition->feeTiers()->create([
                'phase' => $phase,
                'pricing_model' => PricingModel::PerCategoryFirstPlusAdditional,
                'prices' => [
                    'USD' => ['first_entry' => $usdFirst, 'additional_entry' => $usdMore],
                    'BDT' => ['first_entry' => $bdtFirst, 'additional_entry' => $bdtMore],
                ],
            ]);

            foreach ($series as $categoryId) {
                $edition->feeTiers()->create([
                    'phase' => $phase,
                    'category_id' => $categoryId,
                    'pricing_model' => PricingModel::PerEntry,
                    'prices' => ['USD' => ['first_entry' => $usdSeries], 'BDT' => ['first_entry' => $bdtSeries]],
                ]);
            }
        }
    }

    private function coupons(Edition $edition): void
    {
        $make = function (array $attributes) use ($edition): Coupon {
            $coupon = new Coupon($attributes);
            $coupon->edition_id = $edition->id;
            $coupon->save();

            return $coupon;
        };

        $make(['code' => 'WELCOME15', 'description' => 'First-time entrants', 'type' => CouponType::Percent, 'value' => 15, 'audience' => CouponAudience::FirstTime]);
        $make(['code' => 'COMEBACK10', 'description' => 'Thank you for entering before', 'type' => CouponType::Percent, 'value' => 10, 'audience' => CouponAudience::Returning]);
        $make(['code' => 'BDPHOTO500', 'description' => 'Bangladesh photo clubs', 'type' => CouponType::Fixed, 'value' => 50000, 'currency' => 'BDT', 'country_codes' => ['BD'], 'max_uses' => 300]);
        $make(['code' => 'SERIES20', 'description' => 'Series push, after early bird', 'type' => CouponType::Percent, 'value' => 20, 'combinable_with_early_bird' => false, 'min_entries' => 2]);
        $make(['code' => 'FREEENTRY', 'description' => 'One free entry (workshop partners)', 'type' => CouponType::FreeEntries, 'value' => 1, 'max_uses' => 100]);
        $make(['code' => 'SUMMER25', 'description' => 'Expired summer promotion', 'type' => CouponType::Percent, 'value' => 25, 'ends_at' => now()->subMonth(), 'is_active' => false]);

        app(GenerateCoupons::class)->handle($edition, [
            'description' => 'Press and jury guests',
            'type' => CouponType::FreeEntries,
            'value' => 3,
        ], 20, 'PRESS');
    }

    private function categoryRules(CategoryType $type, ColorMode $colour, bool $youth): string
    {
        $items = [
            'Images must be your own work and taken within the last three years.',
            'Standard adjustments (exposure, contrast, colour, cropping, dust removal) are allowed.',
            'Adding, removing or moving elements is not allowed. Composites and generative AI are not accepted.',
            'Upload JPEG files with a long edge of at least '.($youth ? '1600' : '2400').' px, up to 60 MB.',
        ];
        if ($type === CategoryType::Series) {
            $items[] = 'Submit 4 to 8 images in the order they should be viewed, with a statement of up to 200 words.';
        }
        if ($colour === ColorMode::Monochrome) {
            $items[] = 'Black-and-white only. Toning is allowed if it is applied evenly to the whole image.';
        }
        if ($youth) {
            $items[] = 'Open to entrants aged 13–19 on the closing date. Under-18s need a parent’s or guardian’s consent.';
        }

        return '<ul>'.implode('', array_map(fn ($item) => "<li>{$item}</li>", $items)).'</ul>';
    }

    private function jury(Edition $edition, int $count, int $year): void
    {
        $titles = ['Documentary photographer', 'Picture editor, national daily', 'Curator, museum of photography', 'Wildlife photographer', 'Photojournalist', 'Director, photo festival', 'Fine-art photographer', 'Photo editor, travel magazine'];
        $countries = ['BD', 'GB', 'US', 'IN', 'FR', 'JP', 'ZA', 'BR', 'DE', 'KE'];
        $faker = fake();
        $faker->seed($year);

        for ($i = 0; $i < $count; $i++) {
            // Alternate women and men; names match the (hand-picked) portraits.
            $gender = $i % 2 === 0 ? 'female' : 'male';
            $portraits = self::JURY_PORTRAITS[$gender];
            $portrait = $portraits[(intdiv($i, 2) + $year) % count($portraits)];

            $member = new JuryMember([
                'name' => $faker->firstName($gender).' '.$faker->lastName(),
                'country' => $countries[($i + $year) % count($countries)],
                'title' => ['en' => $titles[$i % count($titles)]],
                'bio' => ['en' => '<p>'.$faker->paragraph(4).'</p><p>'.$faker->paragraph(3).'</p>'],
                'website' => 'https://example.com/'.Str::slug($faker->lastName()),
                'sort_order' => $i + 1,
                'is_published' => true,
            ]);
            $member->edition_id = $edition->id;
            $member->save();

            $member->addMedia($this->images->portrait($portrait))->preservingOriginal()->toMediaCollection(JuryMember::PHOTO);
        }
    }

    private function staff(): void
    {
        $staff = [
            [self::ADMIN_EMAIL, 'Demo Admin', Role::SuperAdmin],
            ['manager@example.test', 'Demo Contest Manager', Role::ContestManager],
            ['finance@example.test', 'Demo Finance', Role::Finance],
            ['support@example.test', 'Demo Support', Role::Support],
        ];

        foreach ($staff as [$email, $name, $role]) {
            $user = User::factory()->create(['email' => $email, 'name' => $name, 'country' => 'BD']);
            $user->forceFill([
                'two_factor_secret' => encrypt(self::DEMO_2FA_SECRET),
                'two_factor_recovery_codes' => encrypt((string) json_encode(['demo-recovery-1', 'demo-recovery-2'])),
                'two_factor_confirmed_at' => now(),
            ])->save();
            $user->assignRole($role->value);
        }

        $photographer = User::factory()->create(['email' => self::PHOTOGRAPHER_EMAIL, 'name' => 'Ayesha Rahman', 'country' => 'BD']);
        $photographer->assignRole(Role::Photographer->value);
        $photographer->profileOrCreate()->fill([
            'display_name' => 'Ayesha Rahman', 'city' => 'Dhaka', 'bio' => 'Street and documentary photographer based in Dhaka.',
            'website' => 'https://example.com/ayesha', 'instagram' => 'ayesha.rahman', 'date_of_birth' => '1994-03-12',
        ])->save();
        $photographer->profileOrCreate()->addMedia($this->images->portrait(47))->preservingOriginal()->toMediaCollection(Profile::AVATAR);
    }

    private function photographers(int $count): void
    {
        $roleId = RoleModel::findByName(Role::Photographer->value)->id;
        $countries = array_keys(config('countries'));
        $weighted = [...array_fill(0, 25, 'BD'), ...array_fill(0, 12, 'IN'), ...array_fill(0, 8, 'US'), ...array_fill(0, 6, 'GB'), ...array_fill(0, 3, 'DE'), ...$countries];
        $faker = fake();

        foreach (array_chunk(range(1, $count), 100) as $chunk) {
            $users = User::factory()->count(count($chunk))->sequence(fn () => [
                'country' => $weighted[array_rand($weighted)],
                // Skewed towards recent sign-ups so the dashboard chart has a realistic shape.
                'created_at' => now()->subMinutes((int) (1_000_000 * (random_int(0, 1000) / 1000) ** 2.5)),
                'email_verified_at' => random_int(1, 10) > 1 ? now() : null,
            ])->create();

            DB::table('model_has_roles')->insert($users->map(fn (User $user) => [
                'role_id' => $roleId, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id,
            ])->all());

            DB::table('profiles')->insert($users->map(fn (User $user) => [
                'user_id' => $user->id,
                'display_name' => random_int(0, 3) ? $user->name : null,
                'city' => $faker->city(),
                'bio' => random_int(0, 2) ? $faker->sentence(14) : null,
                'website' => random_int(0, 3) ? null : 'https://example.com/'.Str::slug($user->name),
                'instagram' => random_int(0, 2) ? Str::limit(Str::slug($user->name, '.'), 28, '') : null,
                'date_of_birth' => $faker->dateTimeBetween('-65 years', '-16 years')->format('Y-m-d'),
                'created_at' => $user->created_at,
                'updated_at' => $user->created_at,
            ])->all());
        }

        // Portraits for a few dozen profiles.
        User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::Photographer->value))
            ->where('email', '!=', self::PHOTOGRAPHER_EMAIL)->with('profile')->limit(40)->get()
            ->each(fn (User $user, int $i) => $user->profile?->addMedia($this->images->portrait($i + 1))->preservingOriginal()->toMediaCollection(Profile::AVATAR));
    }

    private function pages(): void
    {
        $bodies = [
            'about' => '<h2>Our mission</h2><p>The International Photography Awards celebrate photographers who show the world with honesty, skill and imagination. Since our first edition we have received entries from more than 140 countries.</p><h2>How it works</h2><p>Entries are judged blind by an international jury of photographers, editors and curators. Every image is seen without the photographer’s name, country or any personal detail.</p><h2>Our partners</h2><p>The awards are supported by photography organisations, publishers and brands who share our commitment to visual storytelling.</p>',
            'rules' => '<h2>1. Eligibility</h2><p>The competition is open to photographers of all levels worldwide, aged 13 or over. Employees of the organiser and their families may not enter.</p><h2>2. Entries</h2><p>Each category sets its own limits on the number of entries, images per series and file requirements.</p><h2>3. Authenticity</h2><p>Images must be your own work. Shortlisted entrants will be asked for original or RAW files.</p><h2>4. Judging</h2><p>Judging is blind. The jury’s decisions are final, subject to the appeals process.</p>',
            'contact' => '<p>Questions about entering, payments or results? Most answers are in our FAQ. If you still need help, send us a message and we will reply within two working days.</p>',
            'fees-and-deadlines' => '<p>Enter early to pay less. Entry fees rise at the end of the early-bird and regular periods. All deadlines are 23:59 in Dhaka time (GMT+6).</p>',
        ];

        foreach ($bodies as $slug => $body) {
            Page::query()->where('slug', $slug)->first()?->update(['body' => ['en' => $body]]);
        }
    }

    private function posts(): void
    {
        $faker = fake();
        $titles = [
            'Entries open for the new edition', 'Meet this year’s jury', 'Five tips for a stronger series', 'Behind the winning image',
            'How our blind judging works', 'Announcing the Youth category', 'Shortlist announced', 'Winners exhibition opens in Dhaka',
            'Interview: Photographer of the Year', 'Why we ask for RAW files', 'Our partners for this edition', 'Early-bird deadline approaching',
            'A decade of documentary photography', 'Editing your images for competition', 'Winners gallery now online', 'Photo walk with the jury',
            'What the jury looks for in street photography', 'New prize: Emerging Talent Award',
        ];

        $author = User::query()->where('email', self::ADMIN_EMAIL)->value('id');
        // Phase 21: these appear as press releases on the press page.
        $pressReleases = ['Shortlist announced', 'Winners exhibition opens in Dhaka', 'Winners gallery now online', 'Our partners for this edition', 'New prize: Emerging Talent Award'];

        foreach ($titles as $i => $title) {
            $post = new Post([
                'tags' => in_array($title, $pressReleases, true) ? [Post::PRESS_TAG] : null,
                'title' => ['en' => $title],
                'excerpt' => ['en' => $faker->sentence(22)],
                'body' => ['en' => '<p>'.implode('</p><p>', $faker->paragraphs(5)).'</p><h2>'.$faker->sentence(4).'</h2><p>'.implode('</p><p>', $faker->paragraphs(3)).'</p>'],
                'published_at' => match (true) {
                    $i === 0 => now()->addDays(5),      // scheduled
                    $i === 1 => null,                   // draft
                    default => now()->subDays(($i - 1) * 9 + random_int(0, 5)),
                },
            ]);
            $post->author_id = $author;
            $post->save();
            $post->addMedia($this->images->photo('post-'.($i + 1)))->preservingOriginal()->toMediaCollection(Post::COVER);
        }
    }

    private function faqs(): void
    {
        $faqs = [
            'Entering' => [
                ['Who can enter?', 'Anyone aged 13 or over, anywhere in the world — amateurs and professionals alike.'],
                ['How many images can I submit?', 'Each category sets its own limit, shown on the category page. You can enter as many categories as you like.'],
                ['Can I enter the same image in two categories?', 'No. Each image can only be entered once per edition.'],
                ['Can I edit my entry after submitting?', 'You can change titles and captions until the entry deadline. Images cannot be replaced after submission.'],
            ],
            'Fees & payments' => [
                ['How much does it cost to enter?', 'Fees depend on when you enter — early-bird entries are cheapest. See Fees & Deadlines for the current prices.'],
                ['Which payment methods do you accept?', 'International cards, and bKash or local cards through SSLCommerz for entrants in Bangladesh.'],
                ['Can I get a refund?', 'Please see our Refund Policy. Fees for entries that were judged are not refundable.'],
            ],
            'Judging' => [
                ['How is judging done?', 'Judging is blind: the jury never sees your name, country or any personal information.'],
                ['Will I be asked for my original files?', 'Shortlisted entrants are asked to provide original or RAW files to verify authenticity.'],
                ['Can AI-generated images be entered?', 'No. Generative AI and composites are not accepted in any category.'],
            ],
            'Results & prizes' => [
                ['When are the results announced?', 'Results are published on the date shown in the timeline. Every entrant receives an email with their result.'],
                ['How are prizes paid?', 'Cash prizes are paid by bank transfer, Wise or Payoneer after the results are published.'],
                ['Do I keep the copyright?', 'Yes. You keep full copyright; we only ask for a limited licence to promote the awards.'],
            ],
            'Technical' => [
                ['What file format should I upload?', 'JPEG, with a long edge of at least 2400 px (1600 px for Youth) and up to 60 MB.'],
                ['My upload stopped — do I need to start again?', 'No. Uploads resume where they stopped, even after closing the page.'],
            ],
        ];

        $order = 1;
        foreach ($faqs as $group => $items) {
            foreach ($items as [$question, $answer]) {
                Faq::create(['question' => ['en' => $question], 'answer' => ['en' => "<p>{$answer}</p>"], 'group' => ['en' => $group], 'sort_order' => $order++, 'is_published' => true]);
            }
        }
    }

    private function terms(): void
    {
        $texts = [
            [TermsType::Terms, '<h2>1. About these terms</h2><p>These terms govern your use of the website and your participation in the awards.</p><h2>2. Your account</h2><p>You are responsible for keeping your login details safe.</p><h2>3. Licence</h2><p>You keep copyright in your images and grant us a limited licence to promote the awards.</p>'],
            [TermsType::Privacy, '<h2>What we collect</h2><p>Your name, email, country and the images you enter.</p><h2>How we use it</h2><p>To run the competition, contact you and — only with your consent — send you news.</p><h2>Your rights</h2><p>You can download or delete your data at any time from your account.</p>'],
            [TermsType::Rules, '<h2>Eligibility</h2><p>Open worldwide to photographers aged 13 or over.</p><h2>Authenticity</h2><p>Images must be your own work. No composites or generative AI.</p><h2>Judging</h2><p>Judging is blind and the jury’s decision is final.</p>'],
        ];

        $versions = [];
        foreach ($texts as [$type, $body]) {
            $version = new TermsVersion(['type' => $type, 'version' => '1.0', 'body' => ['en' => $body], 'summary' => ['en' => 'First published version.']]);
            $version->published_at = now()->subMonths(6);
            $version->save();
            $versions[] = $version;
        }

        // Every demo user has accepted the current versions (so the panel is not gated).
        $terms = app(TermsService::class);
        User::query()->each(fn (User $user) => $terms->accept($user, $versions));
    }

    /**
     * Demo entries for the current edition: processed uploads with real derivatives
     * written to the uploads disks, so thumbnails work. Needs reachable storage —
     * for a local demo set UPLOADS_DISK=local and UPLOADS_PUBLIC_DISK=public.
     */
    private function entries(Edition $edition): void
    {
        $disk = (string) config('uploads.disk');
        $probe = app(StorageHealth::class)->probe($disk);

        if (! $probe['ok']) {
            $this->command->warn("  Skipped: the uploads disk \"{$disk}\" is not reachable ({$probe['message']}).");
            $this->command->warn('  For a local demo set UPLOADS_DISK=local and UPLOADS_PUBLIC_DISK=public, then run the seeder again.');

            return;
        }

        $categories = $edition->categories()->get()->keyBy(fn (Category $category): string => (string) $category->getTranslation('name', 'en'));
        $photographer = User::query()->where('email', self::PHOTOGRAPHER_EMAIL)->firstOrFail();

        // The demo photographer: one of each state, including a series.
        $this->demoEntry($photographer, $categories['Street'], EntryStatus::InCart, 1, 'Crossing, 7 a.m.');
        $this->demoEntry($photographer, $categories['Landscape'], EntryStatus::Draft, 1, 'Before the storm');
        $this->demoEntry($photographer, $categories['Photo Story'], EntryStatus::InCart, 5, 'The last ferry');
        $this->demoEntry($photographer, $categories['Documentary'], EntryStatus::Draft, 3, 'River people');

        $entrants = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::Photographer->value))
            ->where('email', '!=', self::PHOTOGRAPHER_EMAIL)->whereNotNull('email_verified_at')
            ->inRandomOrder()->limit($this->entrantCount)->get();
        $faker = fake();

        $age = app(AgePolicy::class);

        foreach ($entrants as $entrant) {
            // Only categories the entrant's age allows (youth range, minimum age).
            $allowed = $categories->filter(fn (Category $category) => $age->errors($entrant, $category) === []);

            if ($allowed->isEmpty()) {
                continue;
            }

            // Entrants under 18 have a parent's confirmed consent, so they can pay.
            if ($age->isMinor($entrant, $edition)) {
                $consent = new GuardianConsent(['user_id' => $entrant->id, 'edition_id' => $edition->id, 'guardian_name' => $faker->name(), 'guardian_email' => $faker->safeEmail(), 'requested_ip' => $faker->ipv4(), 'requested_at' => now()->subDays(3)]);
                $consent->issueToken();
                $consent->forceFill(['confirmed_at' => now()->subDays(2), 'confirmed_ip' => $faker->ipv4(), 'confirmed_user_agent' => 'Mozilla/5.0'])->save();
            }

            foreach ($allowed->random(min($allowed->count(), random_int(1, 3))) as $category) {
                $series = $category->type === CategoryType::Series;
                $this->demoEntry(
                    $entrant,
                    $category,
                    $faker->randomElement([EntryStatus::Draft, EntryStatus::InCart, EntryStatus::InCart]),
                    $series ? random_int((int) $category->series_min_images, (int) $category->series_max_images) : 1,
                    ucfirst($faker->words(random_int(2, 4), true)),
                );
            }
        }

        // About half of them already paid: their entries are submitted.
        foreach ($entrants->take(intdiv($entrants->count(), 2)) as $entrant) {
            $this->demoPaidOrder($entrant, $edition);
        }
    }

    /**
     * Checks out the entrant's cart and completes it as if SSLCommerz confirmed it.
     */
    private function demoPaidOrder(User $user, Edition $edition): void
    {
        try {
            $order = app(Checkout::class)->handle($user, $edition->load('phaseWindows'));
        } catch (ValidationException) {
            return; // empty cart
        }

        if ($order->status === OrderStatus::Paid) {
            return;
        }

        $payment = new Payment([
            'gateway' => 'sslcommerz',
            'gateway_transaction_id' => $order->number.'-DEMO',
            'amount' => $order->total,
            'currency' => $order->currency,
            'status' => PaymentStatus::Initiated,
            'raw_response' => ['status' => 'VALID', 'note' => 'Demo data'],
        ]);
        $payment->order()->associate($order)->save();

        app(CompleteOrder::class)->handle($order, $payment);
    }

    private function demoEntry(User $user, Category $category, EntryStatus $status, int $images, string $title): Entry
    {
        $entry = new Entry(['title' => $title, 'ai_declaration' => 'none', 'editing_declaration_accepted' => $status !== EntryStatus::Draft]);
        $entry->forceFill([
            'edition_id' => $category->edition_id,
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => $category->type,
            'code' => app(EntryCodeGenerator::class)->generate($category->edition()->firstOrFail()),
            'status' => $status,
            'statement' => $category->type === CategoryType::Series ? fake()->paragraph(3) : null,
        ])->save();

        for ($position = 1; $position <= $images; $position++) {
            $entry->images()->create([
                'upload_id' => $this->demoUpload($user, $category)->id,
                'position' => $position,
                'title' => $images > 1 ? ucfirst(fake()->words(3, true)) : $title,
                'caption' => fake()->sentence(12),
                'location' => fake()->city().', '.fake()->country(),
                'taken_at' => fake()->dateTimeBetween('-2 years', '-1 week')->format('Y-m-d'),
            ]);
        }

        if ($status === EntryStatus::InCart) {
            app(CartService::class)->openOrCreate($user, $category->edition_id)->items()->create(['entry_id' => $entry->id]);
        }

        return $entry;
    }

    /**
     * A "processed" upload: original and derivatives are real JPEGs made from the
     * cached demo photos (picked from 60 variants, so photos repeat across entries).
     */
    private function demoUpload(User $user, Category $category): Upload
    {
        $source = $this->images->photo('entry-'.random_int(1, 60), 1600, 1067);
        $image = imagecreatefromjpeg($source) ?: throw new RuntimeException("Unreadable demo image {$source}");
        [$width, $height] = [imagesx($image), imagesy($image)];

        $upload = new Upload([
            'user_id' => $user->id,
            'edition_id' => $category->edition_id,
            'category_id' => $category->id,
            'disk' => (string) config('uploads.disk'),
            'path' => '',
            'original_name' => 'IMG_'.random_int(1000, 9999).'.jpg',
            'declared_mime' => 'image/jpeg',
            'declared_size' => (int) filesize($source),
        ]);
        $upload->id = (string) Str::uuid();
        $upload->path = Upload::originalKey((int) $category->edition()->value('year'), $user->id, $upload->id, 'jpg');
        $upload->forceFill([
            'status' => UploadStatus::Ready,
            'width' => $width,
            'height' => $height,
            'sha256' => hash_file('sha256', $source),
            'attached_at' => now(),
            'meta' => ['real_mime' => 'image/jpeg', ...$this->demoExif()],
        ])->save();

        Storage::disk($upload->disk)->put($upload->path, (string) file_get_contents($source));

        $keys = UploadFiles::derivativeKeys($upload->id);
        foreach (['thumb' => 400, 'preview' => 1600, 'public' => 1200] as $kind => $longEdge) {
            $scaled = imagescale($image, $longEdge) ?: $image;
            ob_start();
            imagejpeg($scaled, null, 82);
            Storage::disk(UploadFiles::diskFor($kind))->put($keys[$kind], (string) ob_get_clean());
        }

        return $upload;
    }

    private function audience(): void
    {
        $faker = fake();

        foreach (range(1, $this->subscriberCount) as $i) {
            $subscriber = new NewsletterSubscriber(['email' => "reader{$i}@example.test", 'locale' => 'en', 'source' => $faker->randomElement(['footer', 'home', 'blog'])]);
            $subscriber->forceFill([
                'token' => hash('sha256', Str::random(40)),
                'confirmed_at' => $i % 5 ? now()->subDays(random_int(1, 400)) : null,
                'unsubscribed_at' => $i % 23 === 0 ? now()->subDays(random_int(1, 30)) : null,
                'created_at' => now()->subDays(random_int(1, 400)),
            ])->save();
        }

        foreach (range(1, $this->notifyCount) as $i) {
            (new NotifyRequest(['email' => "notify{$i}@example.test", 'locale' => 'en', 'source' => 'home']))
                ->forceFill(['token' => hash('sha256', Str::random(40)), 'confirmed_at' => $i % 4 ? now()->subDays(random_int(1, 90)) : null])
                ->save();
        }

        $subjects = ['Question about series entries', 'Payment did not go through', 'Can I change my category?', 'Invoice for my entries', 'Upload keeps failing', 'Press enquiry', 'Partnership proposal', 'Youth category age limit'];
        foreach (range(1, $this->messageCount) as $i) {
            $message = ContactMessage::create([
                'name' => $faker->name(),
                'email' => $faker->safeEmail(),
                'subject' => $subjects[$i % count($subjects)],
                'message' => $faker->paragraphs(2, true),
                'ip' => $faker->ipv4(),
                'user_agent' => 'Mozilla/5.0',
            ]);
            $message->forceFill([
                'created_at' => now()->subHours($i * 7),
                'handled_at' => $i > 12 ? now()->subHours($i * 7 - 3) : null,
            ])->save();
        }
    }

    /**
     * A believable delivery log: receipts and confirmations for the paid orders,
     * a round of deadline reminders, and a few bounces and complaints that ended
     * up on the suppression list. (Mail is faked while seeding, so nothing is sent.)
     */
    private function emailHistory(): void
    {
        $log = function (User $user, string $key, EmailCategory $category, string $subject, EmailStatus $status, CarbonImmutable $at, ?string $error = null) {
            $row = EmailLog::query()->create([
                'user_id' => $user->id,
                'email' => $user->email,
                'template_key' => $key,
                'category' => $category,
                'subject' => $subject,
                'status' => $status,
                'provider_message_id' => $status === EmailStatus::Sent ? Str::uuid()->toString() : null,
                'error' => $error,
                'sent_at' => in_array($status, [EmailStatus::Sent, EmailStatus::Bounced, EmailStatus::Complained], true) ? $at : null,
            ]);
            $row->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        };

        Order::query()->whereNotNull('paid_at')->with('user', 'edition')->get()->each(function (Order $order) use ($log) {
            $at = CarbonImmutable::parse($order->paid_at);
            $log($order->user, 'entry.submitted', EmailCategory::Transactional, "Your entries for {$order->edition->name} are submitted", EmailStatus::Sent, $at);
            $log($order->user, 'payment.received', EmailCategory::Transactional, "Payment received — order {$order->number}", EmailStatus::Sent, $at->addMinute());
        });

        $edition = Edition::query()->active()->first();
        $photographers = User::query()->role(Role::Photographer->value)->inRandomOrder()->limit(24)->get();

        foreach ($photographers as $i => $user) {
            $at = CarbonImmutable::now()->subDays(2)->subMinutes($i * 3);
            $status = match (true) {
                $i === 3 => EmailStatus::OptedOut,
                $i === 7 => EmailStatus::Bounced,
                $i === 11 => EmailStatus::Complained,
                default => EmailStatus::Sent,
            };

            $log($user, 'reminder.deadline', EmailCategory::Reminders, '7 days left to enter '.($edition->name ?? 'the contest'), $status, $at,
                $status === EmailStatus::Bounced ? '550 5.1.1 The email account that you tried to reach does not exist' : null);

            if ($edition !== null) {
                ReminderSend::claim($user->email, "deadline:{$edition->id}:168h", $user->id);
            }

            if ($status === EmailStatus::Bounced) {
                EmailSuppression::suppress($user->email, 'bounce', 'postmark', 'HardBounce: 550 5.1.1 user unknown');
            }

            if ($status === EmailStatus::Complained) {
                EmailSuppression::suppress($user->email, 'complaint', 'postmark', 'Marked as spam');
            }
        }

        EmailSuppression::suppress('old-address@example.test', 'manual', null, 'Asked by phone to stop all email');

        $log($photographers->first() ?? User::query()->firstOrFail(), 'reminder.cart_abandoned', EmailCategory::Reminders,
            'Your '.($edition->name ?? 'contest').' entries are waiting in your cart', EmailStatus::Sent, CarbonImmutable::now()->subHours(5));
    }

    /**
     * Something to review in Admin → Entries / Duplicates / Users: a few
     * moderated entries, duplicate flags between submitted images, one blocked
     * account.
     */
    private function operations(Edition $edition): void
    {
        $admin = User::query()->where('email', self::ADMIN_EMAIL)->first();
        $submitted = Entry::query()->where('edition_id', $edition->id)->where('status', EntryStatus::Submitted)
            ->with('images')->inRandomOrder()->limit(12)->get();

        if ($admin === null || $submitted->count() < 6) {
            return;
        }

        $moderate = app(ModerateEntry::class);
        $moderate->handle($submitted[0], ModerationAction::Reject, $admin, 'The entry contains a watermark, signature or border.');
        $moderate->handle($submitted[1], ModerationAction::Disqualify, $admin, 'Undeclared use of generative AI.');
        $moderate->handle($submitted[2], ModerationAction::Withdraw, $admin, 'The entrant asked by email to withdraw this entry.');

        // Duplicate flags: one identical file, two near matches (one by the same photographer).
        foreach ([[3, 4, 0, true], [5, 6, 4, false], [7, 8, 9, false]] as [$a, $b, $distance, $exact]) {
            $left = $submitted[$a]->images->first();
            $right = $submitted[$b]->images->first() ?? null;

            if ($left === null || $right === null) {
                continue;
            }

            UploadDuplicate::query()->firstOrCreate(
                ['upload_id' => $left->upload_id, 'matched_upload_id' => $right->upload_id],
                ['distance' => $distance, 'exact' => $exact, 'same_user' => $submitted[$a]->user_id === $submitted[$b]->user_id],
            );
        }

        $spammer = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::Photographer->value))
            ->where('email', '!=', self::PHOTOGRAPHER_EMAIL)->doesntHave('entries')->inRandomOrder()->first();
        $spammer?->forceFill(['blocked_at' => now()->subDays(3), 'blocked_reason' => 'Created several accounts to get the first-entry discount.'])->save();
    }

    /**
     * Admin → Privacy requests has something to show: exports, a scheduled and a
     * completed deletion, a guardian consent still waiting, cookie choices.
     */
    private function privacy(Edition $edition): void
    {
        $people = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::Photographer->value))
            ->where('email', '!=', self::PHOTOGRAPHER_EMAIL)->whereNull('blocked_at')->inRandomOrder()->limit(8)->get();

        if ($people->count() < 5) {
            return;
        }

        PrivacyRequest::query()->create(['user_id' => $people[0]->id, 'type' => PrivacyRequestType::Export, 'status' => PrivacyRequestStatus::Ready,
            'completed_at' => now()->subHours(5), 'expires_at' => now()->addDays(6)]);
        PrivacyRequest::query()->create(['user_id' => $people[1]->id, 'type' => PrivacyRequestType::Export, 'status' => PrivacyRequestStatus::Expired,
            'completed_at' => now()->subDays(20), 'expires_at' => now()->subDays(13)]);
        PrivacyRequest::query()->create(['user_id' => $people[2]->id, 'type' => PrivacyRequestType::Deletion, 'status' => PrivacyRequestStatus::Scheduled,
            'scheduled_for' => now()->addDays(9)]);
        PrivacyRequest::query()->create(['user_id' => null, 'type' => PrivacyRequestType::Deletion, 'status' => PrivacyRequestStatus::Completed,
            'outcome' => 'deleted', 'scheduled_for' => now()->subDays(30), 'completed_at' => now()->subDays(30)]);

        $waiting = new GuardianConsent(['user_id' => $people[3]->id, 'edition_id' => $edition->id, 'guardian_name' => 'Rokeya Begum',
            'guardian_email' => 'rokeya.guardian@example.test', 'requested_ip' => '203.0.113.20', 'requested_at' => now()->subHours(20)]);
        $waiting->issueToken();
        $waiting->save();

        foreach ($people as $i => $person) {
            CookieConsent::query()->create(['consent_id' => (string) Str::uuid(), 'user_id' => $person->id,
                'categories' => $i % 3 === 0 ? ['necessary'] : ['necessary', 'analytics', 'marketing']]);
        }
    }

    /**
     * A jury of five demo judges (linked to the public profiles, the first one
     * chairing), plus your own judge login from credentials.txt; an open
     * screening round with two judges per entry for the busiest category, a
     * draft "all judges" round for the next one, and one conflict of interest.
     */
    private function judging(Edition $edition): void
    {
        $profiles = $edition->juryMembers()->orderBy('sort_order')->get();

        foreach (range(1, 5) as $i) {
            $user = User::factory()->create(['email' => "judge{$i}@example.test", 'name' => $profiles[$i - 1]->name ?? "Demo Judge {$i}"]);
            $user->forceFill(['two_factor_secret' => encrypt(self::DEMO_2FA_SECRET), 'two_factor_confirmed_at' => now()])->save();
            $user->assignRole(Role::Judge->value);

            Judge::query()->create(['user_id' => $user->id, 'edition_id' => $edition->id, 'jury_member_id' => $profiles[$i - 1]->id ?? null,
                'is_chair' => $i === 1, 'is_active' => true, 'invited_at' => now()->subDays(10)]);
        }

        // Your own judge login (credentials.txt), if it is not an entrant.
        User::query()->role(Role::Judge->value)->where('email', 'not like', '%@example.test')->get()
            ->reject(fn (User $user) => $user->entries()->where('edition_id', $edition->id)->exists())
            ->each(fn (User $user) => Judge::query()->firstOrCreate(['user_id' => $user->id, 'edition_id' => $edition->id], ['is_active' => true, 'invited_at' => now()]));

        $busiest = $edition->categories()->withCount(['entries' => fn ($q) => $q->where('status', EntryStatus::Submitted)])->get()
            ->sortByDesc('entries_count')->values();

        if ($busiest->isEmpty() || $busiest[0]->entries_count === 0) {
            return;
        }

        $make = function (Category $category, string $name, RoundStage $stage, ?int $perEntry) use ($edition): JudgingRound {
            $round = new JudgingRound(['name' => $name, 'category_id' => $category->id, 'stage' => $stage, 'method' => ScoringMethod::Score,
                'scale_min' => 1, 'scale_max' => 10, 'judges_per_entry' => $perEntry, 'show_titles' => true, 'show_series_statement' => true,
                'advance_rule' => 'top_percent', 'advance_value' => 30, 'closes_at' => now()->addWeeks(3)]);
            $round->edition_id = $edition->id;
            $round->sequence = 1;
            $round->save();

            return $round;
        };

        $screening = $make($busiest[0], "{$busiest[0]->name} — screening", RoundStage::Screening, 2);
        app(GenerateAssignments::class)->handle($screening);
        app(TransitionRound::class)->handle($screening, RoundStatus::Open, User::query()->where('email', self::ADMIN_EMAIL)->first());

        // A second category is further along: screening scored in full and advanced into a final round.
        if (isset($busiest[1]) && $busiest[1]->entries_count > 0) {
            $done = $make($busiest[1], "{$busiest[1]->name} — screening", RoundStage::Screening, 2);
            $final = $make($busiest[1], "{$busiest[1]->name} — final", RoundStage::Final, null);
            $final->forceFill(['sequence' => 2, 'advance_rule' => 'manual', 'advance_value' => null])->save();
            app(GenerateAssignments::class)->handle($done);
            app(TransitionRound::class)->handle($done, RoundStatus::Open, User::query()->where('email', self::ADMIN_EMAIL)->first());

            foreach ($done->assignments()->get() as $row) {
                Score::query()->create(['round_id' => $done->id, 'judge_id' => $row->judge_id, 'entry_id' => $row->entry_id,
                    'value' => random_int(3, 10), 'client_revision' => (int) (microtime(true) * 1000)]);
            }

            if ($admin = User::query()->where('email', self::ADMIN_EMAIL)->first()) {
                app(AdvanceRound::class)->handle($done, $admin);
            }
        }

        // One judge knows an entrant in the open round: the entry moves to another judge.
        $assignment = $screening->assignments()->with(['judge', 'entry.user'])->first();

        if ($assignment !== null) {
            app(DeclareConflict::class)->handle($assignment->judge, $assignment->entry->user, null, 'The entrant is a former student of mine.', 'judge', $assignment->judge->user);
        }

        // Judging has started: most judges scored about half of their entries; one flagged an entry for the chair.
        $flagged = false;

        foreach ($screening->assignments()->get() as $i => $row) {
            if ($i % 2 === 1) {
                continue;
            }

            Score::query()->create([
                'round_id' => $screening->id, 'judge_id' => $row->judge_id, 'entry_id' => $row->entry_id,
                'value' => random_int(4, 9),
                'flagged' => ! $flagged,
                'comment' => $flagged ? null : 'Looks heavily composited — please check against the original file.',
                'client_revision' => (int) (microtime(true) * 1000),
            ]);
            $flagged = true;
        }
    }

    /**
     * The shortlist of the advanced round is asked for proof (one entrant already
     * sent a file), and the disqualified entry has a pending appeal.
     */
    private function verificationAndAppeals(Edition $edition): void
    {
        $admin = User::query()->where('email', self::ADMIN_EMAIL)->first();
        $advanced = Entry::query()->where('edition_id', $edition->id)->where('status', EntryStatus::Submitted)
            ->whereIn('id', RoundEntry::query()->whereNotNull('advanced_at')->select('entry_id'))->with('user', 'category')->limit(3)->get();

        if ($admin !== null && $advanced->isNotEmpty()) {
            app(RequestVerification::class)->handle(
                $advanced->modelKeys(),
                [VerificationItem::OriginalFile, VerificationItem::RawFile],
                'Congratulations — your photograph is on the shortlist. Please send the original camera file so the jury can confirm it.',
                now()->addDays(7),
                $admin,
            );

            // The first entrant already answered with a file from the camera.
            $entry = $advanced->first();
            $request = VerificationRequest::query()->where('entry_id', $entry->id)->firstOrFail();
            $file = $this->demoUpload($entry->user, $entry->category);
            $file->forceFill([
                'purpose' => Upload::PURPOSE_VERIFICATION,
                'verification_request_id' => $request->id,
                'original_name' => 'DSC_'.random_int(1000, 9999).'.jpg',
                'attached_at' => null,
                'meta' => ['real_mime' => 'image/jpeg', 'camera_make' => 'NIKON CORPORATION', 'camera_model' => 'NIKON D850', 'lens' => '24-70mm f/2.8',
                    'iso' => 200, 'aperture' => 'f/8', 'shutter' => '1/250', 'derivatives' => ['thumb' => UploadFiles::derivativeKeys($file->id)['thumb']]],
            ])->save();
            // The entered JPEG says another camera body: the comparison highlights it.
            $entry->images()->with('upload')->first()?->upload?->forceFill(['meta' => ['real_mime' => 'image/jpeg', 'camera_make' => 'NIKON CORPORATION',
                'camera_model' => 'NIKON Z 7_2', 'lens' => '24-70mm f/2.8', 'iso' => 200, 'aperture' => 'f/8', 'shutter' => '1/250', 'software' => 'Adobe Lightroom 7.2', 'gps_present' => false]])->save();
            $request->forceFill(['status' => VerificationStatus::Submitted, 'submitted_at' => now()->subHours(5), 'user_notes' => 'Straight from the card, no edits. Happy to send the RAW too.'])->save();
        }

        $disqualified = Entry::query()->where('edition_id', $edition->id)->where('status', EntryStatus::Disqualified)->first();

        if ($disqualified !== null) {
            Appeal::query()->create([
                'entry_id' => $disqualified->id,
                'user_id' => $disqualified->user_id,
                'reason' => 'I did not use any generative AI. The sky was replaced from another frame of the same scene, which the rules allow for this category. I can send both originals.',
            ]);
        }
    }

    /**
     * Last year's edition, judged and published: four entries per category went
     * through screening and a final, every prize has a winner and a citation,
     * certificates are issued and prize payouts are in every state. The demo
     * photographer won Street — First Place and still has to send payment details.
     */
    private function publishedResults(Edition $edition): void
    {
        $admin = User::query()->where('email', self::ADMIN_EMAIL)->first();
        $photographer = User::query()->where('email', self::PHOTOGRAPHER_EMAIL)->first();
        $entrants = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::Photographer->value))
            ->where('email', '!=', self::PHOTOGRAPHER_EMAIL)->whereNotNull('email_verified_at')->inRandomOrder()->limit(30)->get();

        if ($admin === null || $photographer === null || $entrants->count() < 5 || ! app(StorageHealth::class)->probe((string) config('uploads.disk'))['ok']) {
            return;
        }

        $edition->settings = new EditionSettings(entriesEditableAfterSubmission: true, minimumAge: 13, participationCertificates: true, allowMultipleAwards: true);
        $edition->save();

        $faker = fake();
        $citations = [
            'A decisive moment, seen with patience and framed without a wasted inch.',
            'Light does the storytelling here; the jury kept coming back to it.',
            'Tender and unsentimental — a picture that trusts its viewer.',
            'The composition is daring, and it holds together perfectly.',
            'An image that stays with you long after you look away.',
            'Quiet, precise and full of life at its edges.',
        ];
        $pick = 0;
        $rank = function (JudgingRound $round, array $entries, int $advance): void {
            foreach (array_values($entries) as $i => $entry) {
                RoundEntry::query()->forceCreate([
                    'round_id' => $round->id, 'entry_id' => $entry->id,
                    'final_score' => round(9.4 - $i * 0.7 + random_int(0, 20) / 100, 2), 'final_rank' => $i + 1,
                    'advanced_at' => $i < $advance ? now()->subDays(40) : null,
                ]);
            }
        };

        $fourths = [];

        foreach ($edition->categories()->orderBy('sort_order')->get() as $index => $category) {
            $series = $category->type === CategoryType::Series;
            $people = $entrants->slice(($index * 5) % max(1, $entrants->count() - 4), 5)->values();
            $entries = [];

            foreach ($people as $i => $person) {
                $owner = $index === 0 && $i === 0 ? $photographer : $person; // the demo photographer wins the first category
                $title = $index === 0 && $i === 0 ? 'Crossing, 7 a.m.' : ucfirst($faker->words(random_int(2, 3), true));
                $entry = $this->demoEntry($owner, $category, EntryStatus::Submitted, $series ? 4 : 1, $title);
                $entry->forceFill(['submitted_at' => now()->subDays(200 + $i)])->save();
                $entries[] = $entry;
            }

            $make = function (string $name, RoundStage $stage, int $sequence) use ($edition, $category): JudgingRound {
                $round = new JudgingRound(['name' => "{$category->name} — {$name}", 'category_id' => $category->id, 'stage' => $stage, 'method' => ScoringMethod::Score,
                    'scale_min' => 1, 'scale_max' => 10, 'judges_per_entry' => null, 'advance_rule' => 'top_n', 'advance_value' => 3]);
                $round->edition_id = $edition->id;
                $round->sequence = $sequence;
                $round->save();
                $round->forceFill(['status' => RoundStatus::Finalized, 'opens_at' => now()->subDays(160), 'closes_at' => now()->subDays(60), 'advanced_at' => now()->subDays(45)])->save();

                return $round;
            };

            $rank($make('screening', RoundStage::Screening, 1), $entries, 4);
            $rank($make('final', RoundStage::Final, 2), array_slice($entries, 0, 4), 0);
            $fourths[] = $entries[3];

            // Category prizes to the three finalists, in order.
            foreach ($edition->prizes()->where('category_id', $category->id)->orderBy('rank')->get() as $p => $prize) {
                Award::query()->create(['edition_id' => $edition->id, 'prize_id' => $prize->id, 'entry_id' => $entries[$p]->id, 'level' => 'winner',
                    'citation' => ['en' => $citations[$pick++ % count($citations)]], 'sort_order' => $prize->sort_order]);
            }
        }

        // Overall prizes: the best first-place entries, a series, and an honorable mention for a fourth-placed finalist.
        $firsts = Award::query()->where('edition_id', $edition->id)->whereHas('prize', fn ($q) => $q->where('rank', 1)->whereNotNull('category_id'))->pluck('entry_id');
        $seriesEntry = Entry::query()->where('edition_id', $edition->id)->where('type', CategoryType::Series)->whereIn('id', $firsts)->value('id') ?? $firsts[1] ?? $firsts[0];
        $third = $fourths[1]->id ?? $fourths[0]->id; // a finalist without a category prize

        foreach ($edition->prizes()->whereNull('category_id')->orderBy('rank')->get() as $prize) {
            [$entryId, $level] = match ((int) $prize->rank) {
                1 => [$firsts[2] ?? $firsts[0], 'winner'],
                2 => [$seriesEntry, 'winner'],
                default => [$third, 'honorable_mention'],
            };
            Award::query()->create(['edition_id' => $edition->id, 'prize_id' => $prize->id, 'entry_id' => $entryId, 'level' => $level,
                'citation' => ['en' => $citations[$pick++ % count($citations)]], 'sort_order' => 100 + $prize->rank]);
        }

        // A custom winner certificate, the rest use the default design.
        CertificateTemplate::query()->create(['edition_id' => $edition->id, 'type' => 'winner', 'heading' => 'Certificate of Excellence',
            'body' => CertificateType::Winner->defaultBody(), 'orientation' => 'landscape', 'font' => 'serif',
            'text_color' => '#1a1a1a', 'accent_color' => '#8a6d1d', 'layout' => CertificateTemplate::DEFAULT_LAYOUT,
            'signatures' => [['name' => 'Rina Chowdhury', 'title' => 'Chair of the jury', 'image_path' => null], ['name' => 'Arif Hasan', 'title' => 'Festival director', 'image_path' => null]]]);

        app(PublishResults::class)->handle($edition, $admin);
        $edition->forceFill(['results_published_at' => now()->subDays(30)])->save();
        // Issued on publication day: re-render so the PDFs carry that date.
        Certificate::query()->where('edition_id', $edition->id)->update(['issued_at' => now()->subDays(30)]);
        IssueCertificates::dispatchSync($edition);

        // Payouts in every state (the demo photographer's is still waiting for details).
        $statuses = [PayoutStatus::Paid, PayoutStatus::Paid, PayoutStatus::Processing, PayoutStatus::DetailsReceived, PayoutStatus::Failed];
        PrizePayout::query()->whereHas('award', fn ($q) => $q->where('edition_id', $edition->id))->where('user_id', '!=', $photographer->id)
            ->with('user')->orderBy('id')->get()
            ->each(function (PrizePayout $payout, int $i) use ($statuses, $faker, $admin) {
                $status = $statuses[$i % count($statuses)];
                $payout->forceFill([
                    'method' => PayoutMethod::Wise,
                    'details' => ['account_holder' => $payout->user->name, 'email' => $faker->safeEmail()],
                    'details_submitted_at' => now()->subDays(25),
                    'status' => $status,
                    'reference' => in_array($status, [PayoutStatus::Paid, PayoutStatus::Processing], true) ? 'WISE-'.random_int(100000, 999999) : null,
                    'paid_at' => $status === PayoutStatus::Paid ? now()->subDays(12) : null,
                    'notes' => $status === PayoutStatus::Failed ? 'Wise returned the transfer: the email is not linked to an account.' : null,
                    'updated_by' => $admin->id,
                ])->save();
            });
    }

    /**
     * This year's results are being prepared: one category's first prize is
     * already chosen, everything else is still open on the checklist.
     */
    private function resultsInProgress(Edition $edition): void
    {
        $admin = User::query()->where('email', self::ADMIN_EMAIL)->first();
        $finalist = EntryResult::query()->where('edition_id', $edition->id)->where('computed_stage', 'finalist')
            ->whereHas('entry', fn ($q) => $q->where('status', EntryStatus::Submitted))->with('entry')->orderBy('rank')->first();
        $prize = $finalist ? $edition->prizes()->where('category_id', $finalist->entry->category_id)->where('rank', 1)->first() : null;

        if ($admin && $prize) {
            app(AssignAward::class)->handle($prize, $finalist->entry, ResultStage::Winner,
                ['en' => 'Patient, close and never intrusive — the jury was unanimous.'], $admin);
        }

        $edition->settings = new EditionSettings(entriesEditableAfterSubmission: true, minimumAge: 13, participationCertificates: true);
        $edition->save();
    }

    /**
     * Six sponsors with wordmark logos, tiers in both editions, placements,
     * a sponsored prize, 60 days of exposure counts and a sponsor-viewer login.
     */
    private function sponsors(Edition $current, Edition $previous): void
    {
        $brands = [
            // name, colour, mark, tier, placements, description
            ['Lumen Optics', '#c8102e', 'circle', 'Title partner', ['home_strip', 'footer', 'category_page', 'prizes_page', 'results_page', 'emails'], 'Lenses and optics for photographers since 1962. Lumen sponsors the Emerging Talent Award.'],
            ['Aperture House', '#0f766e', 'square', 'Gold', ['home_strip', 'footer', 'results_page'], 'A camera store and rental house with workshops for every level.'],
            ['Papyrus Fine Art Print', '#8a6d1d', 'diamond', 'Gold', ['home_strip', 'footer', 'category_page'], 'Museum-grade prints; every finalist\'s image is printed by Papyrus for the exhibition.'],
            ['Northwind Travel', '#1d4ed8', 'circle', 'Silver', ['footer', 'category_page'], 'Photo tours to the places you have always wanted to shoot.'],
            ['Bengal Tea Co.', '#15803d', 'square', 'Silver', ['footer'], 'Single-estate tea from Sylhet — the official drink of the jury.'],
            ['The Daily Frame', '#1a1a1a', 'diamond', 'Media partner', ['footer', 'emails'], 'A daily newsletter about photography, read by 80,000 photographers.'],
        ];
        $tierRanks = ['Title partner' => 1, 'Gold' => 2, 'Silver' => 3, 'Media partner' => 4];
        $benefits = [
            'Title partner' => 'Name in the contest title, logo on every page and email, the Emerging Talent Award.',
            'Gold' => 'Logo on the home page, results and category pages; exhibition presence.',
            'Silver' => 'Logo in the site footer and on category pages.',
            'Media partner' => 'Logo in the footer and in every email.',
        ];

        $tiers = [];
        foreach ([$current, $previous] as $edition) {
            foreach ($tierRanks as $name => $rank) {
                $tier = new SponsorTier(['name' => $name, 'rank' => $rank, 'benefits' => ['en' => $benefits[$name]]]);
                $tier->edition_id = $edition->id;
                $tier->save();
                $tiers[$edition->id][$name] = $tier->id;
            }
        }

        $dir = storage_path('app/demo-logos');
        Files::ensureDirectoryExists($dir);

        foreach ($brands as $order => [$name, $colour, $mark, $tier, $placements, $about]) {
            $sponsor = Sponsor::query()->create([
                'name' => $name,
                'website' => 'https://'.Str::slug($name).'.example',
                'description' => ['en' => "<p>{$about}</p>"],
                'contact_name' => fake()->name(),
                'contact_email' => 'partners@'.Str::slug($name).'.example',
            ]);

            foreach ([Sponsor::LOGO => '#1a1a1a', Sponsor::LOGO_DARK => '#ffffff'] as $collection => $text) {
                $path = "{$dir}/".Str::slug($name)."-{$collection}.svg";
                Files::put($path, $this->wordmark($name, $colour, $mark, $text));
                $sponsor->addMedia($path)->preservingOriginal()->toMediaCollection($collection);
            }

            foreach ([$current, $previous] as $edition) {
                EditionSponsor::query()->create([
                    'edition_id' => $edition->id, 'sponsor_id' => $sponsor->id, 'tier_id' => $tiers[$edition->id][$tier],
                    'placements' => $placements, 'is_visible' => true, 'sort_order' => $order,
                ]);
            }

            // Exposure: the current edition over 60 days (weekends quieter), last year over its whole run.
            $weight = [6, 4, 4, 2, 1.5, 2.5][$order];
            $rows = [];
            foreach ([[$current, 60], [$previous, 120]] as [$edition, $days]) {
                for ($d = $days; $d >= 1; $d--) {
                    $date = $edition->is($current) ? now()->subDays($d) : now()->subDays(200 + $d);
                    $weekend = in_array($date->dayOfWeekIso, [5, 6], true) ? 0.7 : 1.0; // Friday/Saturday in Dhaka
                    foreach ($placements as $placement) {
                        $base = ['home_strip' => 140, 'footer' => 260, 'category_page' => 90, 'prizes_page' => 40, 'results_page' => 55, 'emails' => 120][$placement];
                        $impressions = (int) round($base * $weight * $weekend * (0.7 + random_int(0, 60) / 100) * (1 + ($days - $d) / $days));
                        $rows[] = [
                            'sponsor_id' => $sponsor->id, 'edition_id' => $edition->id, 'date' => $date->toDateString(), 'placement' => $placement,
                            'impressions' => $impressions, 'clicks' => (int) round($impressions * random_int(4, 22) / 1000),
                            'created_at' => now(), 'updated_at' => now(),
                        ];
                    }
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                SponsorStat::query()->insert($chunk);
            }

            if ($order === 0) {
                // Lumen sponsors the Emerging Talent Award in both years.
                Prize::query()->whereIn('edition_id', [$current->id, $previous->id])->whereNull('category_id')->where('rank', 3)->update(['sponsor_id' => $sponsor->id]);

                $viewer = User::factory()->create(['email' => self::SPONSOR_EMAIL, 'name' => 'Nadia Karim']);
                $viewer->forceFill(['sponsor_id' => $sponsor->id])->save();
                $viewer->assignRole(Role::SponsorViewer->value);
            }
        }
    }

    private function wordmark(string $name, string $colour, string $mark, string $text): string
    {
        $shape = match ($mark) {
            'square' => "<rect x=\"8\" y=\"14\" width=\"36\" height=\"36\" rx=\"4\" fill=\"{$colour}\"/>",
            'diamond' => "<rect x=\"12\" y=\"14\" width=\"30\" height=\"30\" transform=\"rotate(45 27 29)\" fill=\"{$colour}\"/>",
            default => "<circle cx=\"26\" cy=\"32\" r=\"18\" fill=\"{$colour}\"/>",
        };
        $label = htmlspecialchars($name, ENT_XML1);
        $width = 70 + (int) round(mb_strlen($name) * 13.5);

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$width}\" height=\"64\" viewBox=\"0 0 {$width} 64\">{$shape}"
            ."<text x=\"56\" y=\"41\" font-family=\"Georgia, 'Times New Roman', serif\" font-size=\"24\" font-weight=\"700\" letter-spacing=\"0.3\" fill=\"{$text}\">{$label}</text></svg>";
    }

    /**
     * Plausible camera metadata for a demo upload (what ProcessUpload reads from real files).
     *
     * @return array<string, mixed>
     */
    private function demoExif(): array
    {
        $kits = [
            ['NIKON CORPORATION', 'NIKON Z 7_2', ['NIKKOR Z 24-70mm f/4 S', 'NIKKOR Z 85mm f/1.8 S']],
            ['Canon', 'Canon EOS R5', ['RF24-105mm F4 L IS USM', 'RF50mm F1.8 STM']],
            ['SONY', 'ILCE-7M4', ['FE 35mm F1.8', 'FE 70-200mm F2.8 GM OSS II']],
            ['FUJIFILM', 'X-T5', ['XF23mmF1.4 R LM WR', 'XF16-55mmF2.8 R LM WR']],
            ['Apple', 'iPhone 15 Pro', ['iPhone 15 Pro back triple camera 6.765mm f/1.78']],
        ];
        [$make, $model, $lenses] = $kits[array_rand($kits)];
        $lens = $lenses[array_rand($lenses)];
        preg_match('/(\d+)(?:-\d+)?mm/', $lens, $m);

        return [
            'camera_make' => $make,
            'camera_model' => $model,
            'lens' => $lens,
            'focal_length_mm' => (float) ($m[1] ?? 35),
            'aperture' => fake()->randomElement(['1.8', '2.8', '4', '5.6', '8', '11']),
            'shutter' => fake()->randomElement(['1/1000', '1/500', '1/250', '1/125', '1/60', '1/15', '2']),
            'iso' => fake()->randomElement([64, 100, 200, 400, 800, 1600, 3200]),
            'taken_at' => fake()->dateTimeBetween('-2 years', '-2 weeks')->format('Y-m-d H:i'),
            'software' => fake()->randomElement(['Adobe Lightroom Classic 13.2', 'Capture One 23', 'Adobe Photoshop 25.4', null]),
            'colour_profile' => fake()->randomElement(['sRGB IEC61966-2.1', 'Adobe RGB (1998)', 'Display P3']),
            'gps_present' => fake()->boolean(30),
        ];
    }
}
