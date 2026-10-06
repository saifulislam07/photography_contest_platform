<?php

use App\Services\Payments\Gateways\BkashGateway;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Payments\Gateways\InternationalCardGateway;
use App\Services\Payments\Gateways\SSLCommerzGateway;

/*
| Checkout and payment gateways. Gateways are listed to entrants when enabled and
| they support the order currency. Secrets come from .env only.
*/

return [

    // An unpaid order holds its entries and coupon this long.
    'order_ttl_minutes' => (int) env('ORDER_TTL_MINUTES', 60),

    // Reconciliation asks the gateway about payments still open after this long.
    'reconcile_after_minutes' => 15,

    // Prefix of order numbers: PC27-000123 (27 = edition year).
    'order_number_prefix' => 'PC',

    // Queue for gateway notifications (IPN / webhooks) and reconciliation work.
    'queue' => 'payments',

    'gateways' => [

        'sslcommerz' => [
            'driver' => SSLCommerzGateway::class,
            'label' => 'SSLCommerz (bKash, Nagad, cards, net banking)',
            'enabled' => (bool) env('SSLCOMMERZ_ENABLED', false),
            'sandbox' => (bool) env('SSLCOMMERZ_SANDBOX', true),
            'store_id' => env('SSLCOMMERZ_STORE_ID'),
            'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
            'currencies' => ['BDT'],
            'timeout' => 30,
        ],

        // LOCAL/TESTING/STAGING ONLY: a pretend gateway with an approve/decline page, so the
        // whole checkout can be tried (and load-tested, tests/load) without real credentials.
        // It can never be switched on in production.
        'fake' => [
            'driver' => FakeGateway::class,
            'label' => 'Test payment (no real money)',
            'enabled' => (bool) env('PAYMENTS_FAKE_ENABLED', false) && in_array(env('APP_ENV'), ['local', 'testing', 'staging'], true),
            'currencies' => ['USD', 'BDT'],
        ],

        'bkash' => [
            'driver' => BkashGateway::class,
            'label' => 'bKash',
            'enabled' => (bool) env('BKASH_ENABLED', false),
            'sandbox' => (bool) env('BKASH_SANDBOX', true),
            'app_key' => env('BKASH_APP_KEY'),
            'app_secret' => env('BKASH_APP_SECRET'),
            'username' => env('BKASH_USERNAME'),
            'password' => env('BKASH_PASSWORD'),
            'currencies' => ['BDT'],
            'timeout' => 30,
        ],

        // International cards (USD). A documented skeleton until a provider is chosen;
        // see App\Services\Payments\Gateways\InternationalCardGateway.
        'card' => [
            'driver' => InternationalCardGateway::class,
            'label' => 'Credit / debit card',
            'enabled' => (bool) env('INTL_GATEWAY_ENABLED', false),
            'sandbox' => (bool) env('INTL_GATEWAY_SANDBOX', true),
            'public_key' => env('INTL_GATEWAY_PUBLIC_KEY'),
            'secret_key' => env('INTL_GATEWAY_SECRET_KEY'),
            'webhook_secret' => env('INTL_GATEWAY_WEBHOOK_SECRET'),
            'currencies' => ['USD'],
        ],
    ],

];
