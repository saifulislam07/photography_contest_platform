<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Judging\DeclareConflict;
use App\Http\Controllers\Controller;
use App\Models\ConflictOfInterest;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\Judge;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Conflicts of interest of an edition's judges (/admin/editions/{edition}/conflicts).
 */
class ConflictController extends Controller
{
    public function index(Edition $edition): View
    {
        return view('admin::judging.conflicts', [
            'edition' => $edition,
            'conflicts' => ConflictOfInterest::query()->where('edition_id', $edition->id)
                ->with(['judge.user:id,name', 'entrant:id,name,email', 'entry:id,code,title', 'declaredBy:id,name'])
                ->latest('id')->get(),
            'judges' => Judge::query()->where('edition_id', $edition->id)->with('user:id,name')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, Edition $edition, DeclareConflict $declare): RedirectResponse
    {
        $data = $request->validate([
            'judge_id' => ['required', Rule::exists('judges', 'id')->where('edition_id', $edition->id)],
            'entrant_email' => ['nullable', 'email', 'required_without:entry_code'],
            'entry_code' => ['nullable', 'string', 'max:20', 'required_without:entrant_email'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $entrant = filled($data['entrant_email'] ?? null) ? User::query()->where('email', Str::lower(trim((string) $data['entrant_email'])))->first() : null;
        $entry = filled($data['entry_code'] ?? null) ? Entry::query()->where('edition_id', $edition->id)->where('code', strtoupper(trim((string) $data['entry_code'])))->first() : null;

        if (filled($data['entrant_email'] ?? null) && $entrant === null) {
            throw ValidationException::withMessages(['entrant_email' => __('No account uses this address.')]);
        }

        if (filled($data['entry_code'] ?? null) && $entry === null) {
            throw ValidationException::withMessages(['entry_code' => __('No entry with this code in this edition.')]);
        }

        $result = $declare->handle(Judge::query()->findOrFail($data['judge_id']), $entrant, $entry, $data['reason'], 'admin', $request->user());

        return back()->with('status', "Conflict recorded. Assignments removed: {$result['removed']}, reassigned: {$result['reassigned']}.");
    }

    public function destroy(Edition $edition, ConflictOfInterest $conflict): RedirectResponse
    {
        abort_unless($conflict->edition_id === $edition->id, 404);
        $conflict->delete();

        return back()->with('status', 'Conflict removed. Regenerate draft round assignments to use this judge for those entries again.');
    }
}
