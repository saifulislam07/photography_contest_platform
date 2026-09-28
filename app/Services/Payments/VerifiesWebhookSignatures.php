<?php

namespace App\Services\Payments;

use Illuminate\Http\Request;

/**
 * Gateways whose webhooks are signed. The signature is checked on the raw body
 * before anything is queued; unsigned or forged notifications get a 400.
 */
interface VerifiesWebhookSignatures
{
    public function verifyWebhookSignature(Request $request): bool;
}
