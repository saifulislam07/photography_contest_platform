<?php

namespace App\Data;

use App\Enums\EditionPhase;
use App\Models\Edition;
use Carbon\CarbonImmutable;

/**
 * Cache-friendly snapshot of the active edition, returned by current_edition().
 */
final readonly class CurrentEditionData
{
    public function __construct(
        public int $id,
        public string $name,
        public int $year,
        public string $slug,
        public string $timezone,
        public string $currency,
        public EditionPhase $phase,
        public bool $forced,
        public ?EditionPhase $nextPhase,
        public ?CarbonImmutable $nextPhaseAt,
    ) {
        //
    }

    public static function fromModel(Edition $edition, CarbonImmutable $now): self
    {
        $next = $edition->nextPhaseWindowAfter($now);

        return new self(
            id: $edition->id,
            name: $edition->name,
            year: $edition->year,
            slug: $edition->slug,
            timezone: $edition->timezone,
            currency: $edition->default_currency,
            phase: $edition->current_phase,
            forced: $edition->isForced(),
            nextPhase: $next?->phase,
            nextPhaseAt: $next ? CarbonImmutable::instance($next->starts_at) : null,
        );
    }

    /**
     * Scalars only: Laravel's cache refuses to unserialize objects
     * (config cache.serializable_classes = false).
     *
     * @return array<string, int|string|bool|null>
     */
    public function toCache(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'year' => $this->year,
            'slug' => $this->slug,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'phase' => $this->phase->value,
            'forced' => $this->forced,
            'next_phase' => $this->nextPhase?->value,
            'next_phase_at' => $this->nextPhaseAt?->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  array<string, int|string|bool|null>  $data
     */
    public static function fromCache(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            year: (int) $data['year'],
            slug: (string) $data['slug'],
            timezone: (string) $data['timezone'],
            currency: (string) $data['currency'],
            phase: EditionPhase::from((string) $data['phase']),
            forced: (bool) $data['forced'],
            nextPhase: $data['next_phase'] !== null ? EditionPhase::from((string) $data['next_phase']) : null,
            nextPhaseAt: $data['next_phase_at'] !== null ? CarbonImmutable::parse((string) $data['next_phase_at']) : null,
        );
    }

    public function acceptsSubmissions(): bool
    {
        return $this->phase->acceptsSubmissions();
    }

    /**
     * Shape shared with every Inertia page.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'year' => $this->year,
            'slug' => $this->slug,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'phase' => $this->phase->value,
            'phaseLabel' => $this->phase->label(),
            'acceptsSubmissions' => $this->acceptsSubmissions(),
            'nextPhase' => $this->nextPhase?->value,
            'nextPhaseLabel' => $this->nextPhase?->label(),
            'nextPhaseAt' => $this->nextPhaseAt?->toIso8601ZuluString(),
        ];
    }
}
