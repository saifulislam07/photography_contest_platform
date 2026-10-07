<?php

namespace App\Providers;

use App\Jobs\GenerateShareCards;
use App\Listeners\AuthActivitySubscriber;
use App\Listeners\MailDeliverySubscriber;
use App\Listeners\QueueShareCards;
use App\Models\Award;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\EntryResult;
use App\Models\Profile;
use App\Models\PublicVotingRound;
use App\Models\ShareCard;
use App\Models\User;
use App\Services\Gallery\GalleryCache;
use App\Services\Impersonation;
use App\Services\MailConfigurator;
use App\Services\Uploads\MultipartStorage;
use App\Services\Uploads\S3MultipartStorage;
use App\Services\Voting\VotingGallery;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Resolved lazily so a missing bucket config only matters when uploading.
        $this->app->bind(MultipartStorage::class, fn () => new S3MultipartStorage((string) config('uploads.disk')));

        // SMTP settings saved in the admin override MAIL_* from .env.
        $this->app->afterResolving('mail.manager', fn () => $this->app->make(MailConfigurator::class)->apply());

        // Imagick when installed (colour management, TIFF), otherwise GD.
        $this->app->singleton(ImageManager::class, fn () => new ImageManager(
            extension_loaded('imagick') ? new ImagickDriver : new GdDriver,
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $strict = ! $this->app->isProduction();

        Model::preventLazyLoading($strict);
        Model::preventSilentlyDiscardingAttributes($strict);
        Model::preventAccessingMissingAttributes($strict);

        // Admin panel views live in resources/views/admin and are addressed as admin::view.
        View::addNamespace('admin', resource_path('views/admin'));
        Blade::anonymousComponentPath(resource_path('views/admin/components'), 'admin');

        // <script @nonce> — the CSP nonce of this request (App\Http\Middleware\SecurityHeaders).
        Blade::directive('nonce', fn () => '<?php if ($__nonce = \Illuminate\Support\Facades\Vite::cspNonce()) echo \'nonce="\'.e($__nonce).\'"\'; ?>');

        // Super-admins pass every gate and policy check.
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(8));

        Event::subscribe(AuthActivitySubscriber::class);
        Event::subscribe(MailDeliverySubscriber::class);
        Event::subscribe(QueueShareCards::class);

        // An entry that leaves the running (withdrawn, disqualified…) loses its share cards (Phase 24).
        Entry::updated(fn (Entry $entry) => $entry->wasChanged('status') && ShareCard::query()->where('entry_id', $entry->id)->exists()
            ? GenerateShareCards::dispatch($entry) : null);

        // While staff impersonate a user, everything logged records who really did it.
        Activity::saving(function (Activity $activity) {
            if ($this->app->bound('session') && ($id = session(Impersonation::SESSION_KEY))) {
                $activity->properties = collect($activity->properties)->put('impersonator_id', $id);
            }
        });

        $this->configureRateLimiting();
        $this->flushGalleryOnChanges();
    }

    /**
     * The winners gallery is cached; anything that changes what it shows clears it (Phase 21).
     */
    private function flushGalleryOnChanges(): void
    {
        $flush = fn () => app(GalleryCache::class)->flush();

        foreach ([Award::class, EntryResult::class] as $model) {
            $model::saved($flush);
            $model::deleted($flush);
        }

        Entry::updated(fn (Entry $entry) => $entry->wasChanged(['status', 'title', 'statement']) ? $flush() : null);
        EntryImage::updated(fn (EntryImage $image) => $image->wasChanged(['title', 'caption', 'location']) ? $flush() : null);
        Edition::updated(fn (Edition $edition) => $edition->wasChanged(['results_published_at', 'name']) ? $flush() : null);
        Profile::saved(fn (Profile $profile) => $profile->wasRecentlyCreated || $profile->wasChanged(['show_in_gallery', 'display_name', 'bio']) ? $flush() : null);
        User::updated(fn (User $user) => $user->wasChanged(['name', 'country']) ? $flush() : null);

        // People's Choice pages share the cache (Phase 22); the menu link has its own key.
        $voting = function () use ($flush) {
            $flush();
            VotingGallery::forgetNav();
        };
        PublicVotingRound::saved($voting);
        PublicVotingRound::deleted($voting);
    }

    private function configureRateLimiting(): void
    {
        // Contact form: a few messages per visitor, and a daily cap.
        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinutes(10, 3)->by('contact:'.$request->ip()),
            Limit::perDay(20)->by('contact-day:'.$request->ip()),
        ]);

        // Upload API: starting/completing uploads, and the (much more frequent) part signing.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(30)->by('uploads:'.($request->user()->id ?? $request->ip())));
        RateLimiter::for('upload-parts', fn (Request $request) => Limit::perMinute(1200)->by('upload-parts:'.($request->user()->id ?? $request->ip())));

        // Outgoing mail, shared by all queue workers (TemplateMailable middleware).
        RateLimiter::for('mail', fn () => Limit::perMinute(max(1, (int) config('notifications.rate_limit_per_minute'))));

        // Judging area: generous for keyboard scoring, but capped (counts are logged in judge_activity).
        RateLimiter::for('judge-api', fn (Request $request) => Limit::perMinute(600)->by('judge:'.($request->user()->id ?? $request->ip())));

        // People's Choice votes (Phase 22): per visitor IP, on top of Turnstile and the per-address email limit.
        RateLimiter::for('votes', fn (Request $request) => [
            Limit::perMinute(max(1, (int) config('voting.rate_limits.per_minute')))->by('vote:'.$request->ip()),
            Limit::perHour(max(1, (int) config('voting.rate_limits.per_hour')))->by('vote-hour:'.$request->ip()),
        ]);

        // Notify-me and newsletter sign-ups.
        RateLimiter::for('subscribe', fn (Request $request) => [
            Limit::perMinute(5)->by('subscribe:'.$request->ip()),
            Limit::perHour(20)->by('subscribe-hour:'.$request->ip()),
        ]);
    }
}
