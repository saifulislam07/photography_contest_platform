<?php

namespace App\Http\Controllers\Account;

use App\Actions\Orders\Checkout;
use App\Actions\Orders\ReleaseOrder;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\User;
use App\Services\Payments\GatewayManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Starts payment of the cart: creates the order and sends the entrant to the
 * chosen gateway (or straight to the result page for a zero total).
 */
class CheckoutController extends Controller
{
    public function store(Request $request, Checkout $checkout, GatewayManager $gateways, ReleaseOrder $release): Response
    {
        /** @var User $user */
        $user = $request->user();
        $current = current_edition();
        abort_if($current === null, 404);
        $edition = Edition::query()->with('phaseWindows')->findOrFail($current->id);

        $request->validate(['gateway' => ['nullable', 'string', 'max:30']]);

        $order = $checkout->handle($user, $edition);

        if ($order->status === OrderStatus::Paid) {
            return to_route('account.orders.show', $order);
        }

        $choice = (string) $request->input('gateway');
        $allowed = collect($gateways->availableFor($order->currency))->pluck('key');

        if (! $allowed->contains($choice)) {
            $release->handle($order, OrderStatus::Cancelled);

            throw ValidationException::withMessages(['gateway' => __('Choose a payment method.')]);
        }

        try {
            $redirect = $gateways->get($choice)->initiate($order);
        } catch (RuntimeException $e) {
            report($e);
            $release->handle($order, OrderStatus::Failed);

            return back()->withErrors(['gateway' => $e->getMessage()]);
        }

        if ($redirect->method === 'POST') {
            $request->session()->put('payment_redirect', ['url' => $redirect->url, 'fields' => $redirect->fields]);

            return Inertia::location(route('payments.redirect'));
        }

        // A full page load to the gateway (it is not part of our Inertia app).
        return Inertia::location($redirect->url);
    }

    /**
     * Auto-submitting form for gateways that expect a POST.
     */
    public function postRedirect(Request $request): View|RedirectResponse
    {
        $target = $request->session()->pull('payment_redirect');

        return is_array($target) ? view('payments.redirect', $target) : to_route('account.cart');
    }
}
