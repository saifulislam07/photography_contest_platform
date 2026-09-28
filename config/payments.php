<?php

use App\Services\Payments\Gateways\FakeGateway;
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

        // LOCAL/TESTING ONLY: a pretend gateway with an approve/decline page, so the
        // whole checkout can be tried without real credentials.
        'fake' => [
            'driver' => FakeGateway::class,
            'label' => 'Test payment (no real money)',
            'enabled' => (bool) env('PAYMENTS_FAKE_ENABLED', false) && in_array(env('APP_ENV'), ['local', 'testing'], true),
            'currencies' => ['USD', 'BDT'],
        ],

        // Phase 11B: bKash (BDT) and the international card gateway (USD).
    ],

];
