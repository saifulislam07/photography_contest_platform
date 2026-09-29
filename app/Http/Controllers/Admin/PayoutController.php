<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payouts\UpdatePayout;
use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\PrizePayout;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

/**
 * Admin → Prize payouts (finance): who is owed what, their payment details
 * (decrypted only on the detail page, and every view is logged), status updates.
 */
class PayoutController extends Controller
{
    public function index(Request $request): View
    {
        $status = PayoutStatus::tryFrom((string) $request->query('status'));

        return view('admin::payouts.index', [
            'payouts' => PrizePayout::query()
                ->with(['user:id,name,email,country', 'award.prize', 'award.entry:id,code,title', 'award.edition:id,name'])
                ->when($status, fn ($q, $s) => $q->where('status', $s))
                ->orderByRaw("FIELD(status, 'details_received', 'processing', 'failed', 'awaiting_details', 'paid')")
                ->latest('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'counts' => PrizePayout::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'owed' => PrizePayout::query()->where('status', '!=', PayoutStatus::Paid)->selectRaw('currency, sum(amount) as total')->groupBy('currency')->pluck('total', 'currency'),
        ]);
    }

    public function show(Request $request, PrizePayout $payout): View
    {
        $payout->load(['user.profile', 'award.prize', 'award.entry.category', 'award.edition']);

        if ($payout->details !== null) {
            activity('payouts')->causedBy($request->user())->performedOn($payout)->event('details_viewed')->log('Payment details viewed');
        }

        return view('admin::payouts.show', [
            'payout' => $payout,
            'fields' => $payout->method?->fields() ?? [],
            'statuses' => PayoutStatus::cases(),
            'history' => Activity::query()->where('subject_type', $payout->getMorphClass())->where('subject_id', $payout->id)
                ->with('causer')->latest('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, PrizePayout $payout, UpdatePayout $update): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(PayoutStatus::class)],
            'reference' => ['nullable', 'string', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $update->handle($payout, PayoutStatus::from($data['status']), $data['reference'] ?? null, $data['notes'] ?? null, $user);

        return back()->with('status', 'Payout updated — the winner has been emailed if the status changed.');
    }
}
