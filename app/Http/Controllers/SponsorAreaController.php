<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\SponsorController;
use App\Models\Sponsor;
use App\Models\User;
use App\Services\Sponsors\SponsorReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /sponsor — a sponsor's own contacts see their exposure report and download
 * the PDF. Nothing about other sponsors, entrants or the admin.
 */
class SponsorAreaController extends Controller
{
    public function dashboard(Request $request, SponsorReport $reports): View
    {
        $sponsor = $this->sponsor($request);
        $editions = $reports->editions($sponsor);
        $edition = $editions->firstWhere('id', $request->integer('edition')) ?? $editions->first();

        return view('sponsor.dashboard', [
            'sponsor' => $sponsor,
            'editions' => $editions,
            'report' => $edition ? $reports->build($sponsor, $edition) : null,
        ]);
    }

    public function pdf(Request $request, SponsorReport $reports): Response
    {
        $sponsor = $this->sponsor($request);
        $edition = $reports->editions($sponsor)->firstWhere('id', $request->integer('edition')) ?? abort(404);

        return SponsorController::pdfResponse($reports->build($sponsor, $edition));
    }

    private function sponsor(Request $request): Sponsor
    {
        /** @var User $user */
        $user = $request->user();

        return $user->sponsor ?? abort(403);
    }
}
