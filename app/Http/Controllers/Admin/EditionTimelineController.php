<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Editions\SaveEditionPhaseWindows;
use App\Enums\EditionPhase;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EditionTimelineController extends Controller
{
    public function edit(Edition $edition): View
    {
        $edition->load('phaseWindows');

        return view('admin::editions.timeline', [
            'edition' => $edition,
            'phases' => EditionPhase::schedulable(),
            'windows' => $edition->phaseWindows->keyBy(fn ($window) => $window->phase->value),
        ]);
    }

    public function update(Request $request, Edition $edition, SaveEditionPhaseWindows $saveWindows): RedirectResponse
    {
        $request->validate(['phases' => ['array']]);

        /** @var array<string, string|null> $phases */
        $phases = $request->input('phases', []);

        $saveWindows->handle($edition, $phases);

        return redirect()->route('admin.editions.show', $edition)->with('status', 'Phase timeline saved.');
    }
}
