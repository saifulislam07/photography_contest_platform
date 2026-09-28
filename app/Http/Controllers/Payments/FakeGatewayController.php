<?php

namespace App\Http\Controllers\Payments;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * LOCAL/TESTING ONLY: the "payment page" of the fake gateway.
 */
class FakeGatewayController extends Controller
{
    public function show(string $transaction): View
    {
        $payment = $this->payment($transaction);

        return view('payments.fake', ['payment' => $payment->load('order')]);
    }

    public function decide(Request $request, string $transaction): RedirectResponse
    {
        $payment = $this->payment($transaction);
        $decision = (string) $request->validate(['decision' => ['required', 'in:approve,decline,cancel']])['decision'];

        if ($payment->status->isOpen()) {
            $payment->forceFill(['raw_response' => ['fake_decision' => $decision]])->save();
        }

        $outcome = ['approve' => 'success', 'decline' => 'fail', 'cancel' => 'cancel'][$decision];

        return redirect()->route('payments.return', ['fake', $outcome, 'tran_id' => $payment->gateway_transaction_id]);
    }

    private function payment(string $transaction): Payment
    {
        abort_unless((bool) config('payments.gateways.fake.enabled'), 404);

        return Payment::query()->where('gateway', 'fake')->where('gateway_transaction_id', $transaction)
            ->where('status', '!=', PaymentStatus::Succeeded->value)
            ->firstOrFail();
    }
}
