<?php

namespace App\Http\Controllers\Site;

use App\Enums\SponsorPlacement;
use App\Http\Controllers\Controller;
use App\Models\Sponsor;
use App\Services\Sponsors\SponsorCounter;
use App\Services\Sponsors\SponsorDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Sponsor exposure, counted per day and placement without any visitor data:
 * outbound clicks go through /go/s/{sponsor}/{placement}; strips report what
 * they showed to /go/i (a beacon, so no CSRF token).
 */
class SponsorTrackingController extends Controller
{
    public function __construct(
        private readonly SponsorDirectory $directory,
        private readonly SponsorCounter $counter,
    ) {
        //
    }

    public function click(Sponsor $sponsor, string $placement): RedirectResponse
    {
        $where = SponsorPlacement::tryFrom($placement) ?? abort(404);

        if (($editionId = $this->directory->editionShowing($sponsor, $where)) !== null) {
            $this->counter->record($sponsor->id, $editionId, $where, SponsorCounter::CLICKS);
        }

        if (blank($sponsor->website)) {
            return redirect()->route('sponsors');
        }

        $url = (string) $sponsor->website;
        $query = http_build_query([...(array) config('sponsors.utm'), 'utm_campaign' => $where->value]);

        return redirect()->away($url.(str_contains($url, '?') ? '&' : '?').$query);
    }

    public function impressions(Request $request): Response
    {
        $data = $request->validate([
            'placement' => ['required', 'string'],
            'sponsors' => ['required', 'array', 'max:40'],
            'sponsors.*' => ['string', 'max:120'],
        ]);

        $where = SponsorPlacement::tryFrom($data['placement']);

        $editionId = current_edition()?->id;

        if ($where !== null && $where !== SponsorPlacement::Emails && $editionId !== null) {
            $shown = array_column($this->directory->for($where), 'id', 'slug');

            foreach (array_unique($data['sponsors']) as $slug) {
                if (isset($shown[$slug])) {
                    $this->counter->record($shown[$slug], $editionId, $where, SponsorCounter::IMPRESSIONS);
                }
            }
        }

        return response()->noContent();
    }
}
