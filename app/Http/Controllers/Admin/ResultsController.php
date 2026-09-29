<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Results\ComputeResults;
use App\Actions\Results\OverrideResult;
use App\Actions\Results\PublishResults;
use App\Enums\PayoutStatus;
use App\Enums\ResultStage;
use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\Certificate;
use App\Models\Edition;
use App\Models\EntryResult;
use App\Models\PrizePayout;
use App\Models\User;
use App\Services\Results\ResultsChecklist;
use App\Services\Uploads\PrivateMediaUrls;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Results: the publishing checklist and moment, and every entry's
 * result (with manual overrides) before the embargo lifts.
 */
class ResultsController extends Controller
{
    public function index(Edition $edition, ResultsChecklist $checklist): View
    {
        $counts = EntryResult::query()->where('edition_id', $edition->id)->selectRaw('stage, count(*) as total')->groupBy('stage')->pluck('total', 'stage');

        return view('admin::results.index', [
            'edition' => $edition,
            'checklist' => $checklist->check($edition),
            'ready' => $checklist->passes($edition),
            'counts' => $counts,
            'total' => $counts->sum(),
            'awards' => Award::query()->where('edition_id', $edition->id)->count(),
            'certificates' => Certificate::query()->where('edition_id', $edition->id)->whereNull('revoked_at')->count(),
            'payouts' => PrizePayout::query()->whereHas('award', fn ($q) => $q->where('edition_id', $edition->id))
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'payoutStatuses' => PayoutStatus::cases(),
            'publishedBy' => $edition->results_published_at ? User::query()->find($edition->getAttribute('results_published_by')) : null,
        ]);
    }

    public function entries(Request $request, Edition $edition, PrivateMediaUrls $media): View
    {
        $stage = ResultStage::tryFrom((string) $request->query('stage'));
        $results = EntryResult::query()->where('edition_id', $edition->id)
            ->with(['entry.user:id,name,email,country', 'entry.category', 'entry.awards.prize', 'entry.images' => fn ($q) => $q->with('upload')->limit(1), 'overrider:id,name'])
            ->when($stage, fn ($q, $s) => $q->where('stage', $s))
            ->when($request->integer('category'), fn ($q, $id) => $q->whereHas('entry', fn ($e) => $e->where('category_id', $id)))
            ->orderByRaw("FIELD(stage, 'winner', 'honorable_mention', 'finalist', 'shortlisted', 'longlisted', 'not_selected')")
            ->orderByRaw('`rank` is null')->orderBy('rank')
            ->paginate(50)->withQueryString();

        $viewer = $request->user();

        return view('admin::results.entries', [
            'edition' => $edition,
            'results' => $results,
            'stage' => $stage,
            'categories' => $edition->categories()->orderBy('sort_order')->get(),
            'thumbs' => $results->getCollection()->mapWithKeys(fn (EntryResult $r) => [
                $r->id => ($upload = $r->entry->images->first()?->upload) ? $media->url($viewer, $upload, 'thumb') : null,
            ]),
            'overridable' => array_filter(ResultStage::cases(), fn (ResultStage $s) => ! $s->atLeast(ResultStage::HonorableMention)),
        ]);
    }

    public function compute(Edition $edition, ComputeResults $compute): RedirectResponse
    {
        abort_if($edition->resultsArePublished(), 409, 'Results are published.');
        $counts = $compute->handle($edition);

        return back()->with('status', 'Results recomputed for '.array_sum($counts).' entries.');
    }

    public function override(Request $request, Edition $edition, EntryResult $entryResult, OverrideResult $override): RedirectResponse
    {

        $data = $request->validate([
            'stage' => ['nullable', Rule::enum(ResultStage::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $override->handle($entryResult, isset($data['stage']) ? ResultStage::from($data['stage']) : null, $data['reason'] ?? null, $user);

        return back()->with('status', isset($data['stage']) ? 'Result overridden.' : 'Override removed.');
    }

    public function schedule(Request $request, Edition $edition): RedirectResponse
    {
        abort_if($edition->resultsArePublished(), 409, 'Results are published.');

        $data = $request->validate(['publish_at' => ['nullable', 'date']]);
        $at = filled($data['publish_at'] ?? null) ? CarbonImmutable::parse($data['publish_at'], $edition->timezone)->utc() : null;

        if ($at !== null && $at->isPast()) {
            return back()->withErrors(['publish_at' => 'Choose a moment in the future.']);
        }

        $edition->forceFill(['results_publish_at' => $at])->save();

        activity('results')->causedBy($request->user())->performedOn($edition)->event('publish_scheduled')
            ->withProperties(['at' => $at?->toIso8601ZuluString()])->log($at ? 'Results publishing scheduled' : 'Scheduled publishing cancelled');

        return back()->with('status', $at ? 'Publishing scheduled for '.$edition->toLocal($at)->format('j M Y, H:i').' ('.$edition->timezone.'). The checklist must be complete by then.' : 'Schedule cancelled.');
    }

    public function publish(Request $request, Edition $edition, PublishResults $publish): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $publish->handle($edition, $user);

        return redirect()->route('admin.editions.results.index', $edition)
            ->with('status', 'Results published. Emails and certificates are on their way.');
    }
}
