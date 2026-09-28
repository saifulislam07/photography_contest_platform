<?php

use App\Jobs\ProcessGatewayWebhook;
use App\Services\Payments\Gateways\InternationalCardGateway;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['payments.gateways.card.enabled' => true, 'payments.gateways.card.webhook_secret' => 'whsec_test']);
    Queue::fake();
});

function postSigned(string $body, ?string $signature)
{
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    if ($signature !== null) {
        $headers['HTTP_X_SIGNATURE'] = $signature;
    }

    return test()->call('POST', route('payments.webhook', 'card'), [], [], [], $headers, $body);
}

it('accepts a correctly signed webhook and queues it', function () {
    $body = json_encode(['type' => 'payment.succeeded', 'data' => ['reference' => 'PC27-000001-ABC']]);

    postSigned($body, InternationalCardGateway::sign($body, 'whsec_test'))->assertOk();

    Queue::assertPushedOn('payments', ProcessGatewayWebhook::class);
});

it('rejects forged, missing, stale or tampered signatures', function (callable $signature) {
    $body = json_encode(['type' => 'payment.succeeded', 'data' => ['reference' => 'PC27-000001-ABC']]);

    postSigned($body, $signature($body))->assertStatus(400);

    Queue::assertNothingPushed();
})->with([
    'wrong secret' => [fn (string $body) => InternationalCardGateway::sign($body, 'someone-else')],
    'missing' => [fn () => null],
    'garbage' => [fn () => 't=1,v1=nothex'],
    'older than 5 minutes' => [fn (string $body) => InternationalCardGateway::sign($body, 'whsec_test', time() - 301)],
    'body changed after signing' => [fn (string $body) => InternationalCardGateway::sign($body.' ', 'whsec_test')],
]);

it('rejects everything when no webhook secret is configured', function () {
    config(['payments.gateways.card.webhook_secret' => null]);
    $body = '{}';

    postSigned($body, InternationalCardGateway::sign($body, ''))->assertStatus(400);
});

it('is not offered to entrants while it is a skeleton', function () {
    config(['payments.gateways.card.enabled' => false]);

    $this->post(route('payments.webhook', 'card'))->assertNotFound();
});
