<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sponsors\InviteSponsorViewer;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\Sponsor;
use App\Models\SponsorStat;
use App\Models\User;
use App\Services\Sponsors\SponsorReport;
use App\Settings\GeneralSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Admin → Sponsors: the sponsors themselves (across editions), their logos,
 * report access for the sponsor's contacts, and the exposure report.
 */
class SponsorController extends Controller
{
    public function index(): View
    {
        $since = now()->subDays(30)->toDateString();

        return view('admin::sponsors.index', [
            'sponsors' => Sponsor::query()->with('media')->withCount(['editions', 'viewers'])->orderBy('name')->get(),
            'last30' => SponsorStat::query()->where('date', '>=', $since)
                ->selectRaw('sponsor_id, sum(impressions) as impressions, sum(clicks) as clicks')->groupBy('sponsor_id')->get()->keyBy('sponsor_id'),
        ]);
    }

    public function create(): View
    {
        return view('admin::sponsors.form', ['sponsor' => new Sponsor, 'locales' => config('contest.locales')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $sponsor = Sponsor::query()->create($this->validated($request));
        $this->saveLogos($request, $sponsor);

        return redirect()->route('admin.sponsors.edit', $sponsor)->with('status', "{$sponsor->name} added. Assign it to an edition under Sponsors of the edition.");
    }

    public function edit(Sponsor $sponsor): View
    {
        return view('admin::sponsors.form', [
            'sponsor' => $sponsor->load(['media', 'viewers', 'editions']),
            'locales' => config('contest.locales'),
        ]);
    }

    public function update(Request $request, Sponsor $sponsor): RedirectResponse
    {
        $sponsor->update($this->validated($request, $sponsor));
        $this->saveLogos($request, $sponsor);

        return back()->with('status', 'Sponsor saved.');
    }

    public function destroy(Sponsor $sponsor): RedirectResponse
    {
        $name = $sponsor->name;
        $sponsor->viewers()->each(fn (User $user) => $user->removeRole(Role::SponsorViewer->value));
        $sponsor->delete(); // assignments and stats cascade; sponsor awards keep their prize

        return redirect()->route('admin.sponsors.index')->with('status', "{$name} deleted.");
    }

    public function invite(Request $request, Sponsor $sponsor, InviteSponsorViewer $invite): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'name' => ['required', 'string', 'max:120']]);

        $invite->handle($sponsor, $data['email'], $data['name'], $request->user());

        return back()->with('status', "Report access sent to {$data['email']}.");
    }

    public function revoke(Request $request, Sponsor $sponsor, User $user): RedirectResponse
    {
        abort_unless($user->sponsor_id === $sponsor->id, 404);

        $user->forceFill(['sponsor_id' => null])->save();
        $user->removeRole(Role::SponsorViewer->value);

        activity('sponsors')->causedBy($request->user())->performedOn($sponsor)->event('viewer_revoked')
            ->withProperties(['email' => $user->email])->log("Report access removed for {$user->email}");

        return back()->with('status', 'Access removed.');
    }

    public function report(Request $request, Sponsor $sponsor, SponsorReport $reports): View
    {
        $editions = $reports->editions($sponsor);
        $edition = $editions->firstWhere('id', $request->integer('edition')) ?? $editions->first();

        return view('admin::sponsors.report', [
            'sponsor' => $sponsor,
            'editions' => $editions,
            'report' => $edition ? $reports->build($sponsor, $edition) : null,
        ]);
    }

    public function pdf(Sponsor $sponsor, Edition $edition, SponsorReport $reports): Response
    {
        return self::pdfResponse($reports->build($sponsor, $edition));
    }

    /**
     * @param  array<string, mixed>  $report  SponsorReport::build()
     */
    public static function pdfResponse(array $report): Response
    {
        /** @var Sponsor $sponsor */
        $sponsor = $report['sponsor'];
        /** @var Edition $edition */
        $edition = $report['edition'];

        return Pdf::loadView('pdf.sponsor-report', ['report' => $report, 'siteName' => app(GeneralSettings::class)->site_name])
            ->setPaper('a4')->setOption('isFontSubsettingEnabled', true)
            ->download(str($sponsor->name)->slug()."-{$edition->year}-report.pdf");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Sponsor $sponsor = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'website' => ['nullable', 'url:https,http', 'max:255'],
            'description' => ['nullable', 'array'],
            'description.*' => ['nullable', 'string', 'max:5000'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'logo' => ['nullable', 'file', 'mimes:svg,png,webp,jpg,jpeg', 'max:2048'],
            'logo_dark' => ['nullable', 'file', 'mimes:svg,png,webp,jpg,jpeg', 'max:2048'],
            'remove_logo_dark' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'website' => $data['website'] ?? null,
            'description' => array_filter((array) ($data['description'] ?? []), fn ($v) => filled($v)),
            'contact_name' => $data['contact_name'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
        ];
    }

    private function saveLogos(Request $request, Sponsor $sponsor): void
    {
        foreach ([Sponsor::LOGO => 'logo', Sponsor::LOGO_DARK => 'logo_dark'] as $collection => $field) {
            if ($request->hasFile($field)) {
                $sponsor->addMediaFromRequest($field)->toMediaCollection($collection);
            }
        }

        if ($request->boolean('remove_logo_dark')) {
            $sponsor->clearMediaCollection(Sponsor::LOGO_DARK);
        }

        $sponsor->touch(); // clears the cached sponsor list
    }
}
