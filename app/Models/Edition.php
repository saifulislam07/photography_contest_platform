<?php

namespace App\Models;

use App\Casts\AsEditionSettings;
use App\Data\EditionSettings;
use App\Enums\EditionPhase;
use App\Services\CurrentEdition;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\EditionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * One yearly edition of the contest. Its phase is driven by EditionPhaseWindow
 * start dates (UTC), cached in current_phase by `editions:sync-phase`.
 *
 * @property EditionPhase $current_phase
 * @property EditionPhase|null $forced_phase
 * @property EditionSettings $settings
 * @property Carbon|null $results_publish_at
 * @property Carbon|null $results_published_at
 */
#[Fillable(['name', 'year', 'timezone', 'default_currency', 'settings'])]
class Edition extends Model
{
    /** @use HasFactory<EditionFactory> */
    use HasFactory, HasSlug, LogsActivity, SoftDeletes;

    protected $attributes = [
        'current_phase' => 'draft',
        'is_active' => false,
    ];

    protected static function booted(): void
    {
        $forget = fn () => app(CurrentEdition::class)->forget();

        static::saved($forget);
        static::deleted($forget);
        static::restored($forget);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'is_active' => 'boolean',
            'current_phase' => EditionPhase::class,
            'forced_phase' => EditionPhase::class,
            'forced_at' => 'datetime',
            'settings' => AsEditionSettings::class,
            'results_publish_at' => 'datetime',
            'results_published_at' => 'datetime',
        ];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('name')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('editions')
            ->logOnly(['name', 'year', 'slug', 'timezone', 'default_currency', 'is_active', 'settings'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Phase windows in chronological order.
     *
     * @return HasMany<EditionPhaseWindow, $this>
     */
    public function phaseWindows(): HasMany
    {
        return $this->hasMany(EditionPhaseWindow::class)->orderBy('starts_at');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<Prize, $this>
     */
    public function prizes(): HasMany
    {
        return $this->hasMany(Prize::class);
    }

    /**
     * @return HasMany<FeeTier, $this>
     */
    public function feeTiers(): HasMany
    {
        return $this->hasMany(FeeTier::class);
    }

    /**
     * @return HasMany<Coupon, $this>
     */
    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    /**
     * @return HasMany<JuryMember, $this>
     */
    public function juryMembers(): HasMany
    {
        return $this->hasMany(JuryMember::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Judge logins (Phase 15); juryMembers are the public profiles.
     *
     * @return HasMany<Judge, $this>
     */
    public function judges(): HasMany
    {
        return $this->hasMany(Judge::class);
    }

    /**
     * @return HasMany<JudgingRound, $this>
     */
    public function rounds(): HasMany
    {
        return $this->hasMany(JudgingRound::class);
    }

    /**
     * People's Choice public votes (Phase 22).
     *
     * @return HasMany<PublicVotingRound, $this>
     */
    public function votingRounds(): HasMany
    {
        return $this->hasMany(PublicVotingRound::class);
    }

    /**
     * @return HasMany<ConflictOfInterest, $this>
     */
    public function conflicts(): HasMany
    {
        return $this->hasMany(ConflictOfInterest::class);
    }

    /**
     * @return HasMany<EntryResult, $this>
     */
    public function entryResults(): HasMany
    {
        return $this->hasMany(EntryResult::class);
    }

    /**
     * @return HasMany<Award, $this>
     */
    public function awards(): HasMany
    {
        return $this->hasMany(Award::class);
    }

    /**
     * @return HasMany<SponsorTier, $this>
     */
    public function sponsorTiers(): HasMany
    {
        return $this->hasMany(SponsorTier::class);
    }

    /**
     * @return HasMany<EditionSponsor, $this>
     */
    public function sponsorAssignments(): HasMany
    {
        return $this->hasMany(EditionSponsor::class);
    }

    /**
     * @return HasMany<Certificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /**
     * @return HasMany<CertificateTemplate, $this>
     */
    public function certificateTemplates(): HasMany
    {
        return $this->hasMany(CertificateTemplate::class);
    }

    /**
     * Results are embargoed until they are published (Phase 18): nothing about
     * stages, awards or scores may reach entrants or the public before this.
     */
    public function resultsArePublished(): bool
    {
        return $this->results_published_at !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function forcedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'forced_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function isForced(): bool
    {
        return $this->forced_phase !== null;
    }

    /**
     * The phase the dates alone put the edition in at the given moment.
     */
    public function scheduledPhaseAt(CarbonInterface $at): EditionPhase
    {
        $phase = EditionPhase::Draft;

        foreach ($this->phaseWindows as $window) {
            if ($window->starts_at->lessThanOrEqualTo($at)) {
                $phase = $window->phase;
            }
        }

        return $phase;
    }

    /**
     * The phase the edition is really in: a forced phase wins over the dates.
     */
    public function effectivePhaseAt(CarbonInterface $at): EditionPhase
    {
        return $this->forced_phase ?? $this->scheduledPhaseAt($at);
    }

    public function acceptsSubmissionsAt(CarbonInterface $at): bool
    {
        return $this->effectivePhaseAt($at)->acceptsSubmissions();
    }

    /**
     * The next scheduled phase change after the given moment (none while forced).
     */
    public function nextPhaseWindowAfter(CarbonInterface $at): ?EditionPhaseWindow
    {
        if ($this->isForced()) {
            return null;
        }

        return $this->phaseWindows->first(fn (EditionPhaseWindow $window) => $window->starts_at->greaterThan($at));
    }

    /**
     * Convert a UTC moment to the edition's local time.
     */
    public function toLocal(CarbonInterface $utc): CarbonImmutable
    {
        return CarbonImmutable::instance($utc)->setTimezone($this->timezone);
    }
}
