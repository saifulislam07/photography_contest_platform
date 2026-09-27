<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Pricing\GenerateCoupons;
use App\Data\Money;
use App\Enums\CouponAudience;
use App\Enums\CouponType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CouponRequest;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Edition;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Coupons of an edition: CRUD, bulk generation with CSV export, and the
 * redemption report.
 */
class CouponController extends Controller
{
    public function index(Request $request, Edition $edition): View
    {
        $coupons = $edition->coupons()
            ->withCount('redemptions')
            ->when($request->filled('batch'), fn ($query) => $query->where('batch', $request->string('batch')))
            ->when($request->filled('q'), fn ($query) => $query->where('code', 'like', '%'.strtoupper((string) $request->string('q')).'%'))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin::coupons.index', [
            'edition' => $edition,
            'coupons' => $coupons,
            'batches' => $edition->coupons()->whereNotNull('batch')->selectRaw('batch, count(*) as total')->groupBy('batch')->orderByDesc('batch')->get(),
            'discounts' => CouponRedemption::query()
                ->whereIn('coupon_id', $edition->coupons()->select('id'))
                ->selectRaw('currency, sum(amount) as total, count(*) as uses')
                ->groupBy('currency')
                ->get(),
        ]);
    }

    public function create(Edition $edition): View
    {
        return view('admin::coupons.form', $this->formData($edition, new Coupon(['type' => CouponType::Percent, 'audience' => CouponAudience::Anyone])));
    }

    public function store(CouponRequest $request, Edition $edition): RedirectResponse
    {
        $coupon = new Coupon($request->couponAttributes($edition));
        $coupon->edition_id = $edition->id;
        $coupon->save();

        return to_route('admin.editions.coupons.index', $edition)->with('status', "Coupon {$coupon->code} created.");
    }

    public function show(Edition $edition, Coupon $coupon): View
    {
        return view('admin::coupons.show', [
            'edition' => $edition,
            'coupon' => $coupon,
            'redemptions' => $coupon->redemptions()->with('user:id,name,email,country')->latest()->paginate(50),
            'totals' => $coupon->redemptions()->selectRaw('currency, sum(amount) as total, count(*) as uses')->groupBy('currency')->get(),
            'reserved' => $coupon->reservations()->activeAt(now())->count(),
        ]);
    }

    public function edit(Edition $edition, Coupon $coupon): View
    {
        return view('admin::coupons.form', $this->formData($edition, $coupon));
    }

    public function update(CouponRequest $request, Edition $edition, Coupon $coupon): RedirectResponse
    {
        $coupon->update($request->couponAttributes($edition));

        return to_route('admin.editions.coupons.index', $edition)->with('status', "Coupon {$coupon->code} saved.");
    }

    public function destroy(Edition $edition, Coupon $coupon): RedirectResponse
    {
        // Used coupons stay for the books; switch them off instead.
        if ($coupon->redemptions()->exists()) {
            return back()->with('error', 'This coupon has been used and cannot be deleted. Deactivate it instead.');
        }

        $coupon->delete();

        return to_route('admin.editions.coupons.index', $edition)->with('status', "Coupon {$coupon->code} deleted.");
    }

    public function bulk(Edition $edition): View
    {
        return view('admin::coupons.bulk', $this->formData($edition, new Coupon(['type' => CouponType::FreeEntries, 'value' => 1, 'audience' => CouponAudience::Anyone])));
    }

    public function bulkStore(CouponRequest $request, Edition $edition, GenerateCoupons $generate): RedirectResponse
    {
        $template = collect($request->couponAttributes($edition))->except(['code', 'max_uses', 'max_uses_per_user'])->all();
        $batch = $generate->handle($edition, $template, $request->integer('count'), (string) $request->input('prefix', ''));

        return to_route('admin.editions.coupons.index', [$edition, 'batch' => $batch])
            ->with('status', "{$request->integer('count')} codes generated. Download them as CSV below.");
    }

    public function export(Request $request, Edition $edition): StreamedResponse
    {
        $batch = (string) $request->string('batch');
        abort_if($batch === '', 404);

        activity('coupons')->performedOn($edition)->event('coupons_exported')->withProperties(['batch' => $batch])->log('Exported coupon codes');

        return response()->streamDownload(function () use ($edition, $batch) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['code', 'type', 'value', 'currency', 'valid_from', 'valid_until', 'used']);

            $edition->coupons()->where('batch', $batch)->withCount('redemptions')->orderBy('code')
                ->each(function (Coupon $coupon) use ($out) {
                    fputcsv($out, [
                        $coupon->code,
                        $coupon->type->value,
                        $coupon->type === CouponType::Fixed ? (new Money($coupon->value, (string) $coupon->currency))->toMajor() : $coupon->value,
                        $coupon->currency,
                        $coupon->starts_at?->toIso8601ZuluString(),
                        $coupon->ends_at?->toIso8601ZuluString(),
                        $coupon->redemptions_count > 0 ? 'yes' : 'no',
                    ]);
                });

            fclose($out);
        }, "coupons-{$batch}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Edition $edition, Coupon $coupon): array
    {
        return [
            'edition' => $edition,
            'coupon' => $coupon,
            'types' => collect(CouponType::cases())->mapWithKeys(fn (CouponType $type) => [$type->value => $type->label()])->all(),
            'audiences' => collect(CouponAudience::cases())->mapWithKeys(fn (CouponAudience $audience) => [$audience->value => $audience->label()])->all(),
            'currencies' => array_combine(Money::currencies(), Money::currencies()),
            'categories' => $edition->categories()->get()->mapWithKeys(fn ($category) => [$category->id => $category->name])->all(),
            // Form value: major units for fixed coupons.
            'value' => $coupon->exists && $coupon->type === CouponType::Fixed
                ? (new Money($coupon->value, (string) $coupon->currency))->toMajor()
                : $coupon->value,
        ];
    }
}
