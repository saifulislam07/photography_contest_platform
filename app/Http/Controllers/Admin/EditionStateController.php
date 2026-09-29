<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Editions\ActivateEdition;
use App\Actions\Editions\ClearForcedEditionPhase;
use App\Actions\Editions\CloneEdition;
use App\Actions\Editions\ForceEditionPhase;
use App\Enums\EditionPhase;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * State-changing actions on an edition: activate, clone, force/clear phase.
 */
class EditionStateController extends Controller
{
    public function activate(Edition $edition, ActivateEdition $activate): RedirectResponse
    {
        $activate->handle($edition);

        return back()->with('status', "{$edition->name} is now the active edition.");
    }

    public function clone(Request $request, Edition $edition, CloneEdition $cloneEdition): RedirectResponse
    {
        $clone = $cloneEdition->handle($edition, $request->boolean('copy_sponsors'));

        return redirect()->route('admin.editions.show', $clone)
            ->with('status', "Created {$clone->name} as a draft with dates shifted by one year.");
    }

    public function force(Request $request, Edition $edition, ForceEditionPhase $force): RedirectResponse
    {
        $data = $request->validate([
            'phase' => ['required', Rule::enum(EditionPhase::class)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $force->handle($edition, EditionPhase::from($data['phase']), $user, $data['reason']);

        return back()->with('status', 'Phase forced. The schedule is ignored until you clear it.');
    }

    public function clearForce(Request $request, Edition $edition, ClearForcedEditionPhase $clear): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $clear->handle($edition, $user);

        return back()->with('status', 'Forced phase cleared. The schedule drives the phase again.');
    }
}
