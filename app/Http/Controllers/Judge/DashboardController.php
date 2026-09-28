<?php

namespace App\Http\Controllers\Judge;

use App\Enums\RoundStatus;
use App\Http\Controllers\Controller;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\Score;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "My rounds": the open rounds this judge has entries in, with progress.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $judges = Judge::query()->where('user_id', $user->id)->active()->get()->keyBy('edition_id');

        $rounds = JudgingRound::query()
            ->whereIn('edition_id', $judges->keys())
            ->where('status', RoundStatus::Open)
            ->with(['category', 'edition'])
            ->orderBy('closes_at')->orderBy('id')
            ->get()
            ->map(function (JudgingRound $round) use ($judges) {
                $judge = $judges[$round->edition_id];
                $assigned = $round->assignments()->where('judge_id', $judge->id)->count();

                if ($assigned === 0) {
                    return null;
                }

                $scores = Score::query()->where('round_id', $round->id)->where('judge_id', $judge->id);

                return [
                    'id' => $round->id,
                    'name' => $round->name,
                    'edition' => $round->edition->name,
                    'category' => $round->scopeLabel(),
                    'method' => $round->method->value,
                    'assigned' => $assigned,
                    'scored' => (clone $scores)->whereNotNull('value')->count(),
                    'flagged' => (clone $scores)->where('flagged', true)->count(),
                    'closesAt' => $round->closes_at?->toIso8601ZuluString(),
                    'timezone' => $round->edition->timezone,
                    'isChair' => $judge->is_chair,
                ];
            })
            ->filter()->values();

        seo()->title(__('Judging'))->noindex();

        return Inertia::render('Judge/Dashboard', ['rounds' => $rounds]);
    }
}
