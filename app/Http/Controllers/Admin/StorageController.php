<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\StorageHealth;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Storage status: disks in use, a connection probe per disk and upload totals.
 */
class StorageController extends Controller
{
    public function show(StorageHealth $health): View
    {
        $disks = [];
        foreach ($health->roles() as $disk => $roles) {
            $disks[$disk] = ['roles' => $roles, 'config' => $health->describe($disk)];
        }

        return view('admin::settings.storage', [
            'disks' => $disks,
            'totals' => $health->uploadTotals(),
            'probes' => session('probes', []),
        ]);
    }

    public function probe(Request $request, StorageHealth $health): RedirectResponse
    {
        $request->validate(['disk' => ['nullable', Rule::in(array_keys($health->roles()))]]);

        $disks = $request->filled('disk') ? [(string) $request->input('disk')] : array_keys($health->roles());
        $probes = [];
        foreach ($disks as $disk) {
            $probes[$disk] = $health->probe($disk);
        }

        $failed = array_keys(array_filter($probes, fn ($probe) => ! $probe['ok']));

        return back()
            ->with('probes', $probes)
            ->with($failed === [] ? 'status' : 'error', $failed === [] ? 'Storage test passed.' : 'Storage test failed for: '.implode(', ', $failed).'.');
    }
}
