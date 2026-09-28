<?php

namespace App\Http\Controllers\Payments;

use App\Actions\Orders\HandleGatewayResult;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessGatewayWebhook;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentLog;
use App\Services\Payments\VerifiesWebhookSignatures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

/**
 * Where gateways send the entrant back (success/fail/cancel) and where they post
 * notifications. No session or CSRF is assumed: payments are found by the
 * gateway transaction id and confirmed server-side by the driver.
 */
class GatewayCallbackController extends Controller
{
    public function __construct(private readonly GatewayManager $gateways)
    {
        //
    }

    public function return(Request $request, string $gateway, string $outcome, HandleGatewayResult $apply): RedirectResponse
    {
        abort_unless(in_array($outcome, ['success', 'fail', 'cancel'], true), 404);
        $driver = $this->driver($gateway);

        $order = $apply->handle($driver->handleReturn($request, $outcome));

        return $order !== null
            ? to_route('account.orders.show', $order)
            : to_route('account.payments')->with('status', 'payment-unknown');
    }

    public function webhook(Request $request, string $gateway): Response
    {
        $driver = $this->driver($gateway); // 404 for unknown/disabled gateways

        if ($driver instanceof VerifiesWebhookSignatures && ! $driver->verifyWebhookSignature($request)) {
            (new PaymentLog)->warning($gateway, 'webhook signature rejected', ['ip' => $request->ip()]);

            return response('Invalid signature', 400);
        }

        (new PaymentLog)->info($gateway, 'webhook received', ['payload' => $request->all()]);
        ProcessGatewayWebhook::dispatch($gateway, $request->all(), array_filter([
            'X-Signature' => $request->header('X-Signature'),
        ]));

        return response('OK', 200);
    }

    private function driver(string $gateway): PaymentGateway
    {
        try {
            return $this->gateways->get($gateway);
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }
}
