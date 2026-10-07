<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Marketing\ScheduleCampaign;
use App\Enums\CampaignSegment;
use App\Enums\CampaignStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CampaignRequest;
use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\User;
use App\Services\Marketing\CampaignAudience;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Admin → Marketing → Campaigns (Phase 24): write a newsletter, pick a segment, preview,
 * send a test to yourself, schedule or send now, and follow the delivery stats.
 */
class CampaignController extends Controller
{
    public function index(): View
    {
        return view('admin::marketing.campaigns.index', [
            'campaigns' => Campaign::query()->with('creator:id,name')->latest()->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin::marketing.campaigns.form', $this->formData(new Campaign([
            'segment' => CampaignSegment::Subscribers,
            'body' => "# Hello {{name}}\n\nWrite your news here.\n\n[button url=\"{{site_url}}\"]Visit the contest[/button]",
        ])));
    }

    public function store(CampaignRequest $request): RedirectResponse
    {
        $campaign = new Campaign($request->campaignData());
        $campaign->created_by = $request->user()?->id;
        $campaign->save();

        return redirect()->route('admin.campaigns.show', $campaign)->with('status', 'Campaign saved as a draft. Preview it, send yourself a test, then schedule it.');
    }

    public function show(Campaign $campaign, CampaignAudience $audience): View
    {
        $editable = $campaign->status->isEditable();

        return view('admin::marketing.campaigns.show', [
            'campaign' => $campaign,
            'stats' => $campaign->stats(),
            'candidates' => $editable ? $audience->candidates($campaign->segment, $campaign->segment_options)->count() : null,
            'reachable' => $editable ? $audience->count($campaign) : null,
            'categoryNames' => Category::query()->whereIn('id', $campaign->segment_options['categories'] ?? [])->with('edition:id,year')->get()
                ->map(fn (Category $c) => $c->name.' ('.$c->edition->year.')'),
            // The email as a recipient sees it (sample name), shown in a sandboxed frame.
            'previewHtml' => (string) ($preview = (new CampaignMail($campaign, ['name' => 'Ayesha']))->to('recipient@example.com'))->render(),
            'previewSubject' => $preview->rendered()->subject,
            'timezone' => $this->timezone(),
        ]);
    }

    public function edit(Campaign $campaign): View
    {
        abort_unless($campaign->status->isEditable(), 403, 'A sent or cancelled campaign cannot be changed.');

        return view('admin::marketing.campaigns.form', $this->formData($campaign));
    }

    public function update(CampaignRequest $request, Campaign $campaign): RedirectResponse
    {
        abort_unless($campaign->status->isEditable(), 403, 'A sent or cancelled campaign cannot be changed.');
        $campaign->fill($request->campaignData())->save();

        return redirect()->route('admin.campaigns.show', $campaign)->with('status', 'Campaign saved.');
    }

    public function destroy(Campaign $campaign): RedirectResponse
    {
        abort_unless($campaign->status === CampaignStatus::Draft, 403, 'Only drafts can be deleted.');
        $campaign->delete();

        return redirect()->route('admin.campaigns.index')->with('status', 'Draft deleted.');
    }

    public function test(Request $request, Campaign $campaign): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            Mail::to($user)->sendNow(new CampaignMail($campaign, ['name' => explode(' ', $user->name)[0]], test: true));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'The test could not be sent: '.$e->getMessage());
        }

        return back()->with('status', 'Test sent to '.$user->email.'.');
    }

    public function schedule(Request $request, Campaign $campaign, ScheduleCampaign $schedule): RedirectResponse
    {
        $data = $request->validate([
            'when' => ['required', 'in:now,later'],
            'scheduled_at' => ['required_if:when,later', 'nullable', 'date', 'after:now'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $at = $data['when'] === 'later' ? CarbonImmutable::parse((string) $data['scheduled_at'], $this->timezone())->utc() : null;

        $schedule->handle($campaign, $at, $user);

        return back()->with('status', $at ? 'Campaign scheduled.' : 'Campaign is being sent — the mail queue paces it.');
    }

    public function cancel(Request $request, Campaign $campaign): RedirectResponse
    {
        if (! $campaign->status->isEditable()) {
            throw ValidationException::withMessages(['schedule' => 'Only a draft or scheduled campaign can be cancelled.']);
        }

        $campaign->forceFill(['status' => CampaignStatus::Cancelled])->save();

        return back()->with('status', 'Campaign cancelled.');
    }

    /**
     * Send times are entered in the active edition's timezone, like the other admin dates.
     */
    private function timezone(): string
    {
        return current_edition()->timezone ?? (string) config('app.timezone');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Campaign $campaign): array
    {
        return [
            'campaign' => $campaign,
            'segments' => CampaignSegment::cases(),
            'countries' => (array) config('countries'),
            'categories' => Category::query()->with('edition:id,name,year')->get()
                ->sortByDesc(fn (Category $c) => [$c->edition->year, -$c->sort_order])->groupBy(fn (Category $c) => $c->edition->name),
            'variables' => [...CampaignMail::VARIABLES, 'site_name', 'site_url', 'support_email', 'unsubscribe_url'],
        ];
    }
}
