<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Judging\GenerateAssignments;
use App\Actions\Judging\TransitionRound;
use App\Enums\AdvanceRule;
use App\Enums\AggregationMethod;
use App\Enums\RoundStage;
use App\Enums\RoundStatus;
use App\Enums\ScoringMethod;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\Judge;
use App\Models\JudgingRound;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Judging rounds of an edition: configuration, entries, assignments and the
 * per-judge load, and opening / closing (/admin/editions/{edition}/rounds).
 */
class JudgingRoundController extends Controller
{
    public function index(Edition $edition): View
    {
        $rounds = JudgingRound::query()->where('edition_id', $edition->id)
            ->with('category')
            ->withCount(['roundEntries', 'assignments'])
            ->orderBy('category_id')->orderBy('sequence')->get();

        return view('admin::judging.rounds', [
            'edition' => $edition,
            'groups' => $rounds->groupBy(fn (JudgingRound $round) => $round->scopeLabel()),
            'judgeCount' => Judge::query()->where('edition_id', $edition->id)->active()->count(),
        ]);
    }

    public function create(Edition $edition): View
    {
        return view('admin::judging.round-form', [
            'edition' => $edition,
            'round' => new JudgingRound(['method' => ScoringMethod::Score, 'stage' => RoundStage::Screening, 'scale_min' => 1, 'scale_max' => 10,
                'show_titles' => true, 'show_series_statement' => true, 'advance_rule' => AdvanceRule::Manual]),
            ...$this->options($edition),
        ]);
    }

    public function store(Request $request, Edition $edition): RedirectResponse
    {
        $data = $this->validated($request, $edition);

        $round = new JudgingRound($data);
        $round->edition_id = $edition->id;
        $round->sequence = (int) JudgingRound::query()->sameScopeAs($round)->max('sequence') + 1;
        $round->save();

        return redirect()->route('admin.editions.rounds.show', [$edition, $round])->with('status', 'Round created. Generate the assignments next.');
    }

    public function show(Edition $edition, JudgingRound $round): View
    {
        $round->load('category')->loadCount(['roundEntries', 'assignments']);

        $loads = $round->assignments()->selectRaw('judge_id, count(*) as aggregate')->groupBy('judge_id')->pluck('aggregate', 'judge_id');
        $judges = Judge::query()->where('edition_id', $edition->id)->with('user:id,name,email')->withCount('conflicts')->orderBy('id')->get();
        $coverage = $round->assignments()->selectRaw('entry_id, count(*) as judges')->groupBy('entry_id')->pluck('judges');

        return view('admin::judging.round', [
            'edition' => $edition,
            'round' => $round,
            'judges' => $judges,
            'loads' => $loads,
            'coverage' => [
                'min' => (int) ($coverage->min() ?? 0),
                'max' => (int) ($coverage->max() ?? 0),
                'unassigned' => $round->round_entries_count - $coverage->count(),
            ],
            'previous' => $round->previousRound(),
        ]);
    }

    public function edit(Edition $edition, JudgingRound $round): View
    {
        abort_unless($round->isEditable(), 409, 'Only draft rounds can be changed.');

        return view('admin::judging.round-form', ['edition' => $edition, 'round' => $round, ...$this->options($edition)]);
    }

    public function update(Request $request, Edition $edition, JudgingRound $round): RedirectResponse
    {
        abort_unless($round->isEditable(), 409, 'Only draft rounds can be changed.');

        $data = $this->validated($request, $edition);
        unset($data['category_id']); // the scope decides the entries; create a new round to change it
        $round->update($data);

        return redirect()->route('admin.editions.rounds.show', [$edition, $round])->with('status', 'Round saved. Regenerate the assignments if you changed judges per entry.');
    }

    public function destroy(Edition $edition, JudgingRound $round): RedirectResponse
    {
        abort_unless($round->isEditable(), 409, 'Only draft rounds can be deleted.');

        $round->delete();

        return redirect()->route('admin.editions.rounds.index', $edition)->with('status', 'Round deleted.');
    }

    public function generate(Request $request, Edition $edition, JudgingRound $round, GenerateAssignments $generate): RedirectResponse
    {
        $summary = $generate->handle($round);

        $message = "{$summary->assignments} assignments for {$summary->entries} entries.";

        if ($summary->shortfalls !== []) {
            return back()->with('error', $message.' Not enough eligible judges (conflicts) for: '.implode(', ', array_slice($summary->shortfalls, 0, 10)).'.');
        }

        return back()->with('status', $message);
    }

    public function transition(Request $request, Edition $edition, JudgingRound $round, TransitionRound $transition): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(RoundStatus::class)]]);
        $to = RoundStatus::from($data['status']);

        $transition->handle($round, $to, $request->user());

        return back()->with('status', $to === RoundStatus::Open ? 'Round open — the judges have been emailed.' : "Round {$to->value}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Edition $edition): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('edition_id', $edition->id)],
            'stage' => ['required', Rule::enum(RoundStage::class)],
            'method' => ['required', Rule::enum(ScoringMethod::class)],
            'scale_min' => ['required_if:method,score', 'nullable', 'integer', 'between:0,100'],
            'scale_max' => ['required_if:method,score', 'nullable', 'integer', 'between:1,100', 'gt:scale_min'],
            'aggregation' => ['nullable', Rule::enum(AggregationMethod::class)],
            'normalize_scores' => ['boolean'],
            'judges_per_entry' => ['nullable', 'integer', 'between:1,50'],
            'show_titles' => ['boolean'],
            'show_captions' => ['boolean'],
            'show_series_statement' => ['boolean'],
            'advance_rule' => ['required', Rule::enum(AdvanceRule::class)],
            'advance_value' => [Rule::requiredIf(fn () => AdvanceRule::tryFrom((string) $request->input('advance_rule'))?->needsValue() ?? false), 'nullable', 'numeric', 'min:0'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after:opens_at'],
        ]);

        $data['aggregation'] ??= AggregationMethod::Mean->value;

        foreach (['show_titles', 'show_captions', 'show_series_statement', 'normalize_scores'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        // Admins enter local times of the edition; the database keeps UTC.
        foreach (['opens_at', 'closes_at'] as $field) {
            $data[$field] = filled($data[$field] ?? null)
                ? CarbonImmutable::parse($data[$field], $edition->timezone)->utc()
                : null;
        }

        if (($data['method'] ?? null) !== ScoringMethod::Score->value) {
            $data['scale_min'] = 1;
            $data['scale_max'] = 10;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function options(Edition $edition): array
    {
        return [
            'categories' => $edition->categories()->get(),
            'stages' => RoundStage::cases(),
            'methods' => ScoringMethod::cases(),
            'rules' => AdvanceRule::cases(),
            'aggregations' => AggregationMethod::cases(),
        ];
    }
}
