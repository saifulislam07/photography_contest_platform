<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Results\AssignAward;
use App\Actions\Results\RemoveAward;
use App\Enums\ResultStage;
use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryResult;
use App\Models\Prize;
use App\Models\User;
use App\Services\Uploads\PrivateMediaUrls;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Results → Awards: every prize of the edition, who holds it and the
 * jury citation. Candidates are the finalists (of the prize's category).
 */
class AwardController extends Controller
{
    public function index(Request $request, Edition $edition, PrivateMediaUrls $media): View
    {
        $prizes = Prize::query()->where('edition_id', $edition->id)->with('category')
            ->orderByRaw('category_id is not null')->orderBy('category_id')->orderBy('rank')->orderBy('sort_order')->get();

        $awards = Award::query()->where('edition_id', $edition->id)
            ->with(['entry.user:id,name,country', 'entry.category', 'entry.images' => fn ($q) => $q->with('upload')->limit(1)])
            ->get()->keyBy('prize_id');

        $finalists = EntryResult::query()->where('edition_id', $edition->id)
            ->whereIn('computed_stage', array_map(fn (ResultStage $s) => $s->value, [ResultStage::Finalist, ResultStage::HonorableMention, ResultStage::Winner]))
            ->with(['entry:id,code,title,category_id,user_id', 'entry.user:id,name'])
            ->orderByRaw('`rank` is null')->orderBy('rank')->get();

        $viewer = $request->user();

        return view('admin::results.awards', [
            'edition' => $edition,
            'groups' => $prizes->groupBy(fn (Prize $prize) => $prize->category ? (string) $prize->category->name : 'Overall prizes'),
            'awards' => $awards,
            'thumbs' => $awards->mapWithKeys(fn (Award $award) => [
                $award->id => ($upload = $award->entry->images->first()?->upload) ? $media->url($viewer, $upload, 'thumb') : null,
            ]),
            'candidates' => fn (Prize $prize) => $finalists->filter(fn (EntryResult $r) => $prize->category_id === null || $r->entry->category_id === $prize->category_id),
            'locales' => config('contest.locales'),
            'published' => $edition->resultsArePublished(),
        ]);
    }

    public function store(Request $request, Edition $edition, AssignAward $assign): RedirectResponse
    {
        $data = $request->validate([
            'prize_id' => ['required', 'integer'],
            'entry_id' => ['required', 'integer'],
            'level' => ['required', Rule::in([ResultStage::Winner->value, ResultStage::HonorableMention->value])],
            'citation' => ['nullable', 'array'],
            'citation.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $prize = Prize::query()->where('edition_id', $edition->id)->findOrFail((int) $data['prize_id']);
        $entry = Entry::query()->findOrFail((int) $data['entry_id']);

        /** @var User $user */
        $user = $request->user();
        $assign->handle($prize, $entry, ResultStage::from((string) $data['level']), (array) ($data['citation'] ?? []), $user);

        return back()->with('status', "{$prize->title}: awarded to {$entry->code}.");
    }

    public function destroy(Request $request, Edition $edition, Award $award, RemoveAward $remove): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $remove->handle($award, $user);

        return back()->with('status', 'Award removed.');
    }
}
