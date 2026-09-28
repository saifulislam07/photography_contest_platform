<?php

namespace App\Jobs;

use App\Actions\Orders\HandleGatewayResult;
use App\Services\Payments\GatewayManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;

/**
 * Processes a gateway notification (IPN / webhook) on the payments queue, so the
 * gateway gets its 200 at once. Safe to run more than once: completion is idempotent.
 */
class ProcessGatewayWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly string $gateway,
        public readonly array $payload,
        public readonly array $headers = [],
    ) {
        $this->onQueue((string) config('payments.queue', 'payments'));
    }

    public function handle(GatewayManager $gateways, HandleGatewayResult $apply): void
    {
        $request = Request::create('/', 'POST', $this->payload);
        foreach ($this->headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        $apply->handle($gateways->get($this->gateway)->handleWebhook($request));
    }
}
