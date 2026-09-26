<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PrizeRequest;
use App\Models\Edition;
use App\Models\Prize;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Prizes of one edition, grouped by category (overall prizes first).
 */
class PrizeController extends Controller
{
    public function index(Edition $edition): View
    {
        $prizes = $edition->prizes()->with('category')->orderBy('rank')->orderBy('sort_order')->get();
        $categories = $edition->categories()->get();

        return view('admin::prizes.index', [
            'edition' => $edition,
            'overall' => $prizes->whereNull('category_id'),
            'groups' => $categories->map(fn ($category) => [
                'category' => $category,
                'prizes' => $prizes->where('category_id', $category->id),
            ]),
        ]);
    }

    public function create(Edition $edition): View
    {
        return view('admin::prizes.form', [
            'edition' => $edition,
            'prize' => new Prize([
                'rank' => 1,
                'currency' => $edition->default_currency,
                'category_id' => request()->integer('category') ?: null,
            ]),
            'categories' => $edition->categories()->get(),
        ]);
    }

    public function store(PrizeRequest $request, Edition $edition): RedirectResponse
    {
        $prize = new Prize($request->prizeData());
        $prize->edition_id = $edition->id;
        $prize->save();

        return redirect()->route('admin.editions.prizes.index', $edition)->with('status', 'Prize created.');
    }

    public function edit(Edition $edition, Prize $prize): View
    {
        return view('admin::prizes.form', [
            'edition' => $edition,
            'prize' => $prize,
            'categories' => $edition->categories()->get(),
        ]);
    }

    public function update(PrizeRequest $request, Edition $edition, Prize $prize): RedirectResponse
    {
        $prize->fill($request->prizeData())->save();

        return redirect()->route('admin.editions.prizes.index', $edition)->with('status', 'Prize updated.');
    }

    public function destroy(Edition $edition, Prize $prize): RedirectResponse
    {
        $prize->delete();

        return redirect()->route('admin.editions.prizes.index', $edition)->with('status', 'Prize deleted.');
    }
}
