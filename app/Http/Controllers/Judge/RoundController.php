<?php

namespace App\Http\Controllers\Judge;

use App\Actions\Judging\DeclareConflict;
use App\Actions\Judging\SaveScore;
use App\Enums\ScoringMethod;
use App\Http\Controllers\Controller;
use App\Http\Resources\JudgeEntryResource;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\RoundAssignment;
use App\Models\Score;
use App\Models\User;
use App\Services\Judging\JudgeAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The judging area of one round: viewer (or ranking board), the paginated
 * entries API, scoring, summary, chair review and conflict declarations.
 * Every response about entries goes through JudgeEntryResource (blind contract).
 */
class RoundController extends Controller
{
    public const PER_PAGE = 100;

    public function __construct(private readonly JudgeAccess $access)
    {
        //
    }

    public function show(Request $request, JudgingRound $round): Response
    {
        $judge = $this->judge($request, $round);

        seo()->title($round->name)->noindex();

        return Inertia::render($round->method === ScoringMethod::Rank ? 'Judge/Ranking' : 'Judge/Viewer', [
            'round' => $this->roundProps($round, $judge),
            'ranking' => $round->method === ScoringMethod::Rank
                ? JudgeEntryResource::collection($this->withScores($this->assignments($round, $judge)->orderBy('id')->get(), $judge))->resolve()
                : null,
        ]);
    }

    /**
     * Paginated, blind entry list for the viewer (filter: all | unscored | scored | flagged).
     */
    public function entries(Request $request, JudgingRound $round): JsonResponse
    {
        $judge = $this->judge($request, $round);
        $data = $request->validate([
            'filter' => ['nullable', Rule::in(['all', 'unscored', 'scored', 'flagged'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,'.self::PER_PAGE],
        ]);

        $query = $this->assignments($round, $judge);
        $scored = fn (QueryBuilder $q) => $q->select(DB::raw(1))->from('scores')
            ->whereColumn('scores.entry_id', 'round_assignments.entry_id')
            ->where('scores.round_id', $round->id)->where('scores.judge_id', $judge->id);

        match ($data['filter'] ?? 'all') {
            'unscored' => $query->whereNotExists(fn ($q) => $scored($q)->whereNotNull('scores.value')),
            'scored' => $query->whereExists(fn ($q) => $scored($q)->whereNotNull('scores.value')),
            'flagged' => $query->whereExists(fn ($q) => $scored($q)->where('scores.flagged', true)),
            default => null,
        };

        // A stable order of its own for each judge, so nobody always sees the same entries first.
        $page = $query->orderByRaw('CRC32(CONCAT(round_assignments.id, ?))', [':'.($round->seed + $judge->id)])
            ->orderBy('round_assignments.id')
            ->paginate((int) ($data['per_page'] ?? self::PER_PAGE));

        $this->access->record($judge, $round);

        return response()->json([
            'data' => JudgeEntryResource::collection($this->withScores($page->getCollection(), $judge))->resolve(),
            'pagination' => [
                'page' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'counts' => $this->counts($round, $judge),
                'expiresAt' => now()->addMinutes(max(1, (int) config('uploads.signed_url_ttl_minutes') - 1))->toIso8601ZuluString(),
            ],
        ]);
    }

    public function score(Request $request, JudgingRound $round, int $assignment, SaveScore $save): JsonResponse
    {
        $judge = $this->judge($request, $round);
        $row = $this->access->assignment($judge, $round, $assignment);
        $row->setRelation('round', $round);

        $data = $request->validate([
            'value' => ['sometimes', 'nullable', 'integer'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'flagged' => ['sometimes', 'boolean'],
            'revision' => ['nullable', 'integer', 'min:0'],
        ]);
        $revision = isset($data['revision']) ? (int) $data['revision'] : null;
        unset($data['revision']);

        $score = $save->handle($row, $data, $revision);
        $this->access->record($judge, $round, 1);

        return response()->json([
            'score' => ['value' => $score->value, 'comment' => $score->comment, 'flagged' => $score->flagged, 'revision' => $score->client_revision],
            'counts' => $this->counts($round, $judge),
        ]);
    }

    /**
     * Several queued changes in one request (the viewer's save queue sends
     * everything pending at once). Each change is saved or rejected on its own.
     */
    public function scores(Request $request, JudgingRound $round, SaveScore $save): JsonResponse
    {
        $judge = $this->judge($request, $round);
        $data = $request->validate([
            'changes' => ['required', 'array', 'max:100'],
            'changes.*.id' => ['required', 'integer'],
            'changes.*.value' => ['sometimes', 'nullable', 'integer'],
            'changes.*.comment' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'changes.*.flagged' => ['sometimes', 'boolean'],
            'changes.*.revision' => ['nullable', 'integer', 'min:0'],
        ]);

        $mine = RoundAssignment::query()->where('round_id', $round->id)->where('judge_id', $judge->id)
            ->whereIn('id', array_column($data['changes'], 'id'))->get()->keyBy('id');
        $saved = [];
        $rejected = [];

        foreach ($data['changes'] as $change) {
            $assignment = $mine[$change['id']] ?? null;

            if ($assignment === null) {
                $rejected[] = ['id' => $change['id'], 'message' => __('Not in your list.')];

                continue;
            }

            try {
                $score = $save->handle(
                    $assignment->setRelation('round', $round),
                    array_intersect_key($change, array_flip(['value', 'comment', 'flagged'])),
                    isset($change['revision']) ? (int) $change['revision'] : null,
                );
                $saved[] = ['id' => $assignment->id, 'score' => ['value' => $score->value, 'comment' => $score->comment, 'flagged' => $score->flagged, 'revision' => $score->client_revision]];
            } catch (ValidationException $e) {
                $rejected[] = ['id' => $assignment->id, 'message' => collect($e->errors())->flatten()->first()];
            }
        }

        $this->access->record($judge, $round, count($saved));

        return response()->json(['saved' => $saved, 'rejected' => $rejected, 'counts' => $this->counts($round, $judge)]);
    }

    /**
     * Ranking rounds: the judge's full order of their entries (best first).
     */
    public function rank(Request $request, JudgingRound $round, SaveScore $save): JsonResponse
    {
        $judge = $this->judge($request, $round);
        abort_unless($round->method === ScoringMethod::Rank, 404);

        $mine = $this->assignments($round, $judge)->pluck('id')->all();
        $data = $request->validate([
            'order' => ['required', 'array', 'size:'.count($mine)],
            'order.*' => ['integer', 'distinct', Rule::in($mine)],
        ]);

        $revision = (int) (microtime(true) * 1000);
        $assignments = RoundAssignment::query()->whereIn('id', $data['order'])->get()->keyBy('id');

        DB::transaction(function () use ($data, $assignments, $round, $save, $revision) {
            foreach (array_values($data['order']) as $position => $id) {
                $assignment = $assignments[$id]->setRelation('round', $round);
                $save->handle($assignment, ['value' => $position + 1], $revision);
            }
        });

        $this->access->record($judge, $round, count($data['order']));

        return response()->json(['saved' => count($data['order'])]);
    }

    public function summary(Request $request, JudgingRound $round): Response
    {
        $judge = $this->judge($request, $round);
        $scores = Score::query()->where('round_id', $round->id)->where('judge_id', $judge->id);

        seo()->title(__('Summary').' — '.$round->name)->noindex();

        return Inertia::render('Judge/Summary', [
            'round' => $this->roundProps($round, $judge),
            'distribution' => (clone $scores)->whereNotNull('value')->selectRaw('value, count(*) as total')->groupBy('value')->orderBy('value')
                ->pluck('total', 'value'),
            'comments' => (clone $scores)->whereNotNull('comment')->count(),
        ]);
    }

    /**
     * The chair's review: entries any judge flagged, with every judge's comment (still blind).
     */
    public function chair(Request $request, JudgingRound $round): Response
    {
        $judge = $this->judge($request, $round);
        abort_unless($judge->is_chair, 404);

        $flaggedEntryIds = Score::query()->where('round_id', $round->id)->where('flagged', true)->pluck('entry_id')->unique();

        // One assignment per flagged entry is enough to show it through the blind resource.
        $assignments = RoundAssignment::query()->where('round_id', $round->id)->whereIn('entry_id', $flaggedEntryIds)
            ->with(['entry.category', 'entry.images.upload'])->get()->unique('entry_id')->values()
            ->each(fn (RoundAssignment $a) => $a->setRelation('round', $round));

        $judges = Judge::query()->where('edition_id', $round->edition_id)->with('user:id,name')->get()->keyBy('id');
        $notes = Score::query()->where('round_id', $round->id)->whereIn('entry_id', $flaggedEntryIds)
            ->where(fn ($q) => $q->where('flagged', true)->orWhereNotNull('comment'))
            ->get()->groupBy('entry_id');

        seo()->title(__('Chair review').' — '.$round->name)->noindex();

        return Inertia::render('Judge/Chair', [
            'round' => $this->roundProps($round, $judge),
            'entries' => $assignments->map(fn (RoundAssignment $a) => [
                'entry' => (new JudgeEntryResource($a))->resolve(),
                'notes' => ($notes[$a->entry_id] ?? collect())->map(fn (Score $s) => [
                    'judge' => $judges[$s->judge_id]->user->name ?? __('Judge'),
                    'value' => $s->value,
                    'flagged' => $s->flagged,
                    'comment' => $s->comment,
                ])->values(),
            ]),
        ]);
    }

    public function conflict(Request $request, JudgingRound $round, int $assignment, DeclareConflict $declare): RedirectResponse
    {
        $judge = $this->judge($request, $round);
        $row = $this->access->assignment($judge, $round, $assignment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $declare->handle($judge, null, $row->entry, $data['reason'], 'judge', $request->user());

        return back()->with('status', __('Thank you. The entry was removed from your list.'));
    }

    private function judge(Request $request, JudgingRound $round): Judge
    {
        /** @var User $user */
        $user = $request->user();

        return $this->access->judgeFor($user, $round);
    }

    /**
     * @return Builder<RoundAssignment>
     */
    private function assignments(JudgingRound $round, Judge $judge): Builder
    {
        return RoundAssignment::query()
            ->where('round_assignments.round_id', $round->id)
            ->where('round_assignments.judge_id', $judge->id)
            ->with(['entry.category', 'entry.images.upload'])
            ->select('round_assignments.*');
    }

    /**
     * Attach the judge's own score to each assignment (for JudgeEntryResource).
     *
     * @param  \Illuminate\Support\Collection<int, RoundAssignment>|Collection<int, RoundAssignment>  $assignments
     * @return \Illuminate\Support\Collection<int, RoundAssignment>
     */
    private function withScores(\Illuminate\Support\Collection $assignments, Judge $judge): \Illuminate\Support\Collection
    {
        $round = $assignments->first()?->round_id;
        $scores = $round === null ? collect() : Score::query()->where('round_id', $round)->where('judge_id', $judge->id)
            ->whereIn('entry_id', $assignments->pluck('entry_id'))->get()->keyBy('entry_id');
        $roundModel = JudgingRound::query()->find($round);

        return $assignments->each(function (RoundAssignment $assignment) use ($scores, $roundModel) {
            $assignment->setRelation('judgeScore', $scores[$assignment->entry_id] ?? null);
            $assignment->setRelation('round', $roundModel);
        });
    }

    /**
     * @return array{all: int, scored: int, unscored: int, flagged: int}
     */
    private function counts(JudgingRound $round, Judge $judge): array
    {
        $all = $round->assignments()->where('judge_id', $judge->id)->count();
        $scores = Score::query()->where('round_id', $round->id)->where('judge_id', $judge->id)
            ->whereIn('entry_id', $round->assignments()->where('judge_id', $judge->id)->select('entry_id'));
        $scored = (clone $scores)->whereNotNull('value')->count();

        return ['all' => $all, 'scored' => $scored, 'unscored' => $all - $scored, 'flagged' => (clone $scores)->where('flagged', true)->count()];
    }

    /**
     * Round settings the judge's screen needs (nothing about entrants).
     *
     * @return array<string, mixed>
     */
    private function roundProps(JudgingRound $round, Judge $judge): array
    {
        $round->loadMissing(['category', 'edition']);

        return [
            'id' => $round->id,
            'name' => $round->name,
            'category' => $round->scopeLabel(),
            'edition' => $round->edition->name,
            'method' => $round->method->value,
            'scaleMin' => $round->scale_min,
            'scaleMax' => $round->scale_max,
            'closesAt' => $round->closes_at?->toIso8601ZuluString(),
            'timezone' => $round->edition->timezone,
            'isChair' => $judge->is_chair,
            'counts' => $this->counts($round, $judge),
            'urls' => [
                'entries' => route('judge.rounds.entries', $round),
                'score' => route('judge.rounds.score', [$round, '__ID__']),
                'scores' => route('judge.rounds.scores', $round),
                'rank' => route('judge.rounds.rank', $round),
                'conflict' => route('judge.rounds.conflict', [$round, '__ID__']),
                'summary' => route('judge.rounds.summary', $round),
                'chair' => $judge->is_chair ? route('judge.rounds.chair', $round) : null,
                'viewer' => route('judge.rounds.show', $round),
                'dashboard' => route('judge.dashboard'),
            ],
        ];
    }
}
