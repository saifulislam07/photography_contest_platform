<?php

namespace App\Services\Sponsors;

use App\Enums\SponsorPlacement;
use App\Models\EditionSponsor;
use App\Models\Sponsor;
use App\Services\CurrentEdition;
use Illuminate\Support\Facades\Cache;

/**
 * The visible sponsors of the active edition, as the public site and emails
 * need them (no contact data). Cached; SponsorDirectory::forget() after changes.
 */
class SponsorDirectory
{
    public function __construct(private readonly CurrentEdition $currentEdition)
    {
        //
    }

    /**
     * @return list<array{id: int, slug: string, name: string, website: string|null, logo: string|null, logoDark: string|null, tier: string|null, tierRank: int, placements: list<string>}>
     */
    public function all(): array
    {
        $editionId = $this->currentEdition->get()?->id;

        if ($editionId === null) {
            return [];
        }

        return Cache::remember(self::key($editionId), (int) config('sponsors.cache_seconds', 600), fn () => EditionSponsor::query()
            ->where('edition_id', $editionId)->where('is_visible', true)
            ->with(['sponsor.media', 'tier'])
            ->get()
            ->sortBy(fn (EditionSponsor $a) => [$a->tier->rank ?? 999, $a->sort_order, $a->sponsor->name])
            ->map(fn (EditionSponsor $a) => [
                'id' => $a->sponsor->id,
                'slug' => $a->sponsor->slug,
                'name' => $a->sponsor->name,
                'website' => $a->sponsor->website,
                'logo' => $a->sponsor->logoUrl(),
                'logoDark' => $a->sponsor->logoUrl(dark: true),
                'tier' => $a->tier?->name,
                'tierRank' => $a->tier->rank ?? 999,
                'placements' => $a->placements ?? [],
            ])->values()->all());
    }

    /**
     * @return list<array{id: int, slug: string, name: string, website: string|null, logo: string|null, logoDark: string|null, tier: string|null, tierRank: int, placements: list<string>}>
     */
    public function for(SponsorPlacement $placement): array
    {
        return array_values(array_filter(
            $this->all(),
            fn (array $sponsor) => $placement === SponsorPlacement::SponsorsPage || in_array($placement->value, $sponsor['placements'], true),
        ));
    }

    /**
     * The shared Inertia prop: what the strips need (the website stays server-side, clicks go through /go).
     *
     * @return list<array{slug: string, name: string, logo: string|null, logoDark: string|null, tier: string|null, placements: list<string>}>
     */
    public function shared(): array
    {
        return array_map(fn (array $s) => [
            'slug' => $s['slug'],
            'name' => $s['name'],
            'logo' => $s['logo'],
            'logoDark' => $s['logoDark'],
            'tier' => $s['tier'],
            'placements' => array_values(array_diff($s['placements'], [SponsorPlacement::Emails->value])),
        ], $this->all());
    }

    /**
     * Is this sponsor shown (visible, in the active edition) at this placement? Returns the edition id.
     */
    public function editionShowing(Sponsor $sponsor, SponsorPlacement $placement): ?int
    {
        foreach ($this->for($placement) as $shown) {
            if ($shown['id'] === $sponsor->id) {
                return $this->currentEdition->get()?->id;
            }
        }

        return null;
    }

    public static function forget(int $editionId): void
    {
        Cache::forget(self::key($editionId));
    }

    private static function key(int $editionId): string
    {
        return "sponsors:edition:{$editionId}";
    }
}
