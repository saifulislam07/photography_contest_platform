<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Judging\AdvanceRound;
use App\Data\RankedEntry;
use App\Enums\RoundStatus;
use App\Enums\VerificationItem;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\RoundEntry;
use App\Models\Score;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\Judging\AdvanceSelector;
use App\Services\Judging\ScoreAggregator;
use App\Services\Uploads\PrivateMediaUrls;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A round's results for admins (not blind): ranking, per-judge scores, ties,
 * missing scores, the cut line of the advance rule, manual include / exclude,
 * advancing, and a CSV export.
 */
class RoundResultsController extends Controller
{
    public function __construct(
        private readonly ScoreAggregator $aggregator,
        private readonly AdvanceSelector $selector,
    ) {
        //
    }

    public function show(Request $request, Edition $edition, JudgingRound $round, PrivateMediaUrls $media): View
    {
        $data = $this->data($round);
        $viewer = $request->user();

        return view('admin::judging.results', [
            ...$data,
            'edition' => $edition,
            'round' => $round->load('category'),
            'thumbs' => $data['entries']->mapWithKeys(fn (Entry $entry) => [
                $entry->id => ($upload = $entry->images->first()?->upload) ? $media->url($viewer, $upload, 'thumb') : null,
            ]),
            'previous' => $round->previousRound(),
            // Latest verification request per entry (Phase 17), to ask the shortlist for proof.
            'verifications' => VerificationRequest::query()->whereIn('entry_id', $data['entries']->keys())
                ->orderBy('id')->get(['id', 'entry_id', 'status'])->keyBy('entry_id'),
            'verificationItems' => VerificationItem::cases(),
        ]);
    }

    /**
     * Include or exclude an entry regardless of the cut line (reason required), or clear the override.
     */
    public function decide(Request $request, Edition $edition, JudgingRound $round, int $entry): RedirectResponse
    {
        abort_if($round->status === RoundStatus::Finalized, 409, 'This round is finalized.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['include', 'exclude', 'clear'])],
            'reason' => ['required_unless:decision,clear', 'nullable', 'string', 'max:500'],
        ]);

        $row = RoundEntry::query()->where('round_id', $round->id)->where('entry_id', $entry)->firstOrFail();
        $clear = $data['decision'] === 'clear';

        $row->update([
            'manual_decision' => $clear ? null : $data['decision'],
            'decision_reason' => $clear ? null : $data['reason'],
            'decided_by' => $clear ? null : $request->user()?->id,
        ]);

        activity('judging')->causedBy($request->user())->performedOn($round)->event('cut_override')
            ->withProperties(['entry_id' => $entry, 'decision' => $data['decision'], 'reason' => $data['reason'] ?? null])
            ->log("Cut line override for entry #{$entry}: {$data['decision']}");

        return back()->with('status', $clear ? 'Override removed.' : 'Entry will be '.($data['decision'] === 'include' ? 'included' : 'excluded').'.');
    }

    public function advance(Request $request, Edition $edition, JudgingRound $round, AdvanceRound $advance): RedirectResponse
    {
        $data = $request->validate(['override_reason' => ['nullable', 'string', 'max:500']]);

        /** @var User $user */
        $user = $request->user();
        $result = $advance->handle($round, $user, $data['override_reason'] ?? null);

        $message = "{$result['selected']} entries advance. The round is finalized.";

        if ($result['next'] !== null) {
            $message .= " They are now in “{$result['next']->name}” — generate its assignments next.";
        }

        return redirect()->route('admin.editions.rounds.results', [$edition, $round])->with('status', $message);
    }

    public function csv(Edition $edition, JudgingRound $round): StreamedResponse
    {
        $data = $this->data($round);
        $filename = str($round->name)->slug().'-results.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['Rank', 'Tie group', 'Entry', 'Title', 'Category', 'Photographer', 'Email', 'Country', 'Score', 'Judges', 'Missing', 'Flags',
                ...$data['judges']->map(fn (Judge $j) => $j->user->name)->all(), 'Cut line', 'Override', 'Override reason', 'Advances']);

            foreach ($data['ranking'] as $row) {
                /** @var RankedEntry $row */
                $entry = $data['entries'][$row->entryId];
                $roundEntry = $data['roundEntries'][$row->entryId];

                fputcsv($out, [
                    $row->rank, $row->tieGroup, $entry->code, $entry->title, $entry->category->name,
                    $entry->user->name, $entry->user->email, $entry->user->country,
                    $row->score, $row->judges, $row->missing, $row->flags,
                    ...$data['judges']->map(fn (Judge $j) => $data['matrix'][$row->entryId][$j->id] ?? '')->all(),
                    in_array($row->entryId, $data['selection']['byRule'], true) ? 'above' : 'below',
                    $roundEntry->manual_decision, $roundEntry->decision_reason,
                    in_array($row->entryId, $data['selection']['selected'], true) ? 'yes' : 'no',
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{ranking: list<RankedEntry>, selection: array{byRule: list<int>, selected: list<int>, tieAtCut: bool, limit: int|null}, entries: Collection<int, Entry>, roundEntries: Collection<int, RoundEntry>, judges: Collection<int, Judge>, matrix: array<int, array<int, int|null>>, missing: int}
     */
    private function data(JudgingRound $round): array
    {
        $ranking = $this->aggregator->rank($round);
        $roundEntries = $round->roundEntries()->get()->keyBy('entry_id');
        $decisions = $roundEntries->whereNotNull('manual_decision')->pluck('manual_decision', 'entry_id')->all();

        $entries = Entry::query()->whereIn('id', $roundEntries->keys())
            ->with(['user:id,name,email,country', 'category', 'images' => fn ($q) => $q->with('upload')->limit(1)])
            ->get()->keyBy('id');

        $judges = Judge::query()->whereIn('id', $round->assignments()->select('judge_id'))->with('user:id,name')->orderBy('id')->get();

        $matrix = [];
        foreach (Score::query()->where('round_id', $round->id)->get(['entry_id', 'judge_id', 'value']) as $score) {
            $matrix[$score->entry_id][$score->judge_id] = $score->value;
        }

        return [
            'ranking' => $ranking,
            'selection' => $this->selector->select($ranking, $round, $decisions),
            'entries' => $entries,
            'roundEntries' => $roundEntries,
            'judges' => $judges,
            'matrix' => $matrix,
            'missing' => array_sum(array_map(fn (RankedEntry $r) => $r->missing, $ranking)),
        ];
    }
}
