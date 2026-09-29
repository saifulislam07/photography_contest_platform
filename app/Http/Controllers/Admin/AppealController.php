<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Appeals\DecideAppeal;
use App\Enums\AppealStatus;
use App\Http\Controllers\Controller;
use App\Models\Appeal;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Appeals: entrants contesting a disqualification.
 */
class AppealController extends Controller
{
    public function index(Request $request): View
    {
        $status = AppealStatus::tryFrom((string) $request->query('status'));

        return view('admin::appeals.index', [
            'appeals' => Appeal::query()
                ->with(['entry.category', 'user:id,name,email', 'decider:id,name'])
                ->when($status, fn ($q, $s) => $q->where('status', $s))
                ->orderByRaw("status = 'pending' desc")->latest('id')
                ->paginate(30)->withQueryString(),
            'status' => $status,
            'pending' => Appeal::query()->where('status', AppealStatus::Pending)->count(),
        ]);
    }

    public function decide(Request $request, Appeal $appeal, DecideAppeal $decide): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['upheld', 'rejected'])],
            'decision' => ['required', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $decide->handle($appeal, $data['outcome'] === 'upheld', $data['decision'], $user);

        return back()->with('status', $data['outcome'] === 'upheld' ? 'Appeal upheld — the entry is restored.' : 'Appeal rejected.');
    }
}
