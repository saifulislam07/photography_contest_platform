<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SponsorPlacement;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\EditionSponsor;
use App\Models\Sponsor;
use App\Models\SponsorStat;
use App\Models\SponsorTier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Sponsors of an edition: the tiers, and which sponsor sits in which
 * tier, where it is shown, whether it is visible and in what order.
 */
class EditionSponsorController extends Controller
{
    public function index(Edition $edition): View
    {
        $assignments = EditionSponsor::query()->where('edition_id', $edition->id)->with(['sponsor.media', 'tier'])->get()
            ->sortBy(fn (EditionSponsor $a) => [$a->tier->rank ?? 999, $a->sort_order, $a->sponsor->name]);

        return view('admin::sponsors.edition', [
            'edition' => $edition,
            'tiers' => SponsorTier::query()->where('edition_id', $edition->id)->withCount('assignments')->orderBy('rank')->get(),
            'assignments' => $assignments,
            'available' => Sponsor::query()->whereNotIn('id', $assignments->pluck('sponsor_id'))->orderBy('name')->get(),
            'placements' => SponsorPlacement::selectable(),
            'totals' => SponsorStat::query()->where('edition_id', $edition->id)
                ->selectRaw('sponsor_id, sum(impressions) as impressions, sum(clicks) as clicks')->groupBy('sponsor_id')->get()->keyBy('sponsor_id'),
            'locales' => config('contest.locales'),
        ]);
    }

    public function storeTier(Request $request, Edition $edition): RedirectResponse
    {
        $tier = new SponsorTier($this->tierData($request));
        $tier->edition_id = $edition->id;
        $tier->save();

        return back()->with('status', "Tier {$tier->name} added.");
    }

    public function updateTier(Request $request, Edition $edition, SponsorTier $sponsorTier): RedirectResponse
    {
        $sponsorTier->update($this->tierData($request));

        return back()->with('status', "Tier {$sponsorTier->name} saved.");
    }

    public function destroyTier(Edition $edition, SponsorTier $sponsorTier): RedirectResponse
    {
        $sponsorTier->delete(); // its sponsors stay, without a tier

        return back()->with('status', 'Tier deleted.');
    }

    public function store(Request $request, Edition $edition): RedirectResponse
    {
        $data = $request->validate([
            'sponsor_id' => ['required', 'integer', Rule::exists('sponsors', 'id'), Rule::unique('edition_sponsor')->where('edition_id', $edition->id)],
            'tier_id' => ['nullable', 'integer', Rule::exists('sponsor_tiers', 'id')->where('edition_id', $edition->id)],
        ]);

        EditionSponsor::query()->create([
            'edition_id' => $edition->id,
            'sponsor_id' => $data['sponsor_id'],
            'tier_id' => $data['tier_id'] ?? null,
            'placements' => [SponsorPlacement::HomeStrip->value, SponsorPlacement::Footer->value],
            'is_visible' => true,
            'sort_order' => (int) EditionSponsor::query()->where('edition_id', $edition->id)->max('sort_order') + 1,
        ]);

        return back()->with('status', 'Sponsor added to the edition. Choose where it is shown.');
    }

    public function update(Request $request, Edition $edition, EditionSponsor $sponsorAssignment): RedirectResponse
    {

        $data = $request->validate([
            'tier_id' => ['nullable', 'integer', Rule::exists('sponsor_tiers', 'id')->where('edition_id', $edition->id)],
            'placements' => ['nullable', 'array'],
            'placements.*' => [Rule::in(array_map(fn (SponsorPlacement $p) => $p->value, SponsorPlacement::selectable()))],
            'is_visible' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $sponsorAssignment->update([
            'tier_id' => $data['tier_id'] ?? null,
            'placements' => array_values(array_unique((array) ($data['placements'] ?? []))),
            'is_visible' => $request->boolean('is_visible'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        activity('sponsors')->causedBy($request->user())->performedOn($edition)->event('sponsor_placements')
            ->withProperties(['sponsor' => $sponsorAssignment->sponsor_id, 'placements' => $sponsorAssignment->placements, 'visible' => $sponsorAssignment->is_visible])
            ->log('Sponsor placements changed');

        return back()->with('status', 'Saved.');
    }

    public function destroy(Edition $edition, EditionSponsor $sponsorAssignment): RedirectResponse
    {
        $sponsorAssignment->delete();

        return back()->with('status', 'Sponsor removed from this edition (its statistics are kept).');
    }

    /**
     * @return array{name: string, rank: int, benefits: array<string, string>}
     */
    private function tierData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'rank' => ['required', 'integer', 'min:1', 'max:99'],
            'benefits' => ['nullable', 'array'],
            'benefits.*' => ['nullable', 'string', 'max:2000'],
        ]);

        return [
            'name' => (string) $data['name'],
            'rank' => (int) $data['rank'],
            'benefits' => array_filter(array_map(fn ($v) => (string) $v, (array) ($data['benefits'] ?? [])), fn ($v) => $v !== ''),
        ];
    }
}
