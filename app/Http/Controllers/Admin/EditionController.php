<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EditionPhase;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EditionRequest;
use App\Models\Edition;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class EditionController extends Controller
{
    public function index(): View
    {
        return view('admin::editions.index', [
            'editions' => Edition::query()->withCount('phaseWindows')->orderByDesc('year')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin::editions.form', ['edition' => new Edition([
            'year' => (int) now()->addYear()->format('Y'),
            'timezone' => 'Asia/Dhaka',
            'default_currency' => 'USD',
        ])]);
    }

    public function store(EditionRequest $request): RedirectResponse
    {
        $edition = Edition::create($request->validated());

        return redirect()->route('admin.editions.show', $edition)->with('status', 'Edition created. Now set its phase timeline.');
    }

    public function show(Edition $edition): View
    {
        $edition->load(['phaseWindows', 'forcedBy']);

        return view('admin::editions.show', [
            'edition' => $edition,
            'scheduledPhase' => $edition->scheduledPhaseAt(now()),
            'nextWindow' => $edition->nextPhaseWindowAfter(now()),
            'phases' => EditionPhase::cases(),
        ]);
    }

    public function edit(Edition $edition): View
    {
        return view('admin::editions.form', ['edition' => $edition]);
    }

    public function update(EditionRequest $request, Edition $edition): RedirectResponse
    {
        $edition->update($request->validated());

        return redirect()->route('admin.editions.show', $edition)->with('status', 'Edition updated.');
    }

    public function destroy(Edition $edition): RedirectResponse
    {
        if ($edition->is_active) {
            return back()->withErrors(['edition' => 'The active edition cannot be deleted. Activate another edition first.']);
        }

        $edition->delete();

        return redirect()->route('admin.editions.index')->with('status', "{$edition->name} deleted.");
    }
}
