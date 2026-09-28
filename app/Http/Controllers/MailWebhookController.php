<?php

namespace App\Http\Controllers;

use App\Services\Mail\BounceProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Bounce and spam-complaint webhooks (docs/email.md). Both providers are
 * authenticated with MAIL_WEBHOOK_SECRET; anything unauthenticated is a 401
 * and never touches the suppression list.
 */
class MailWebhookController extends Controller
{
    public function __construct(private readonly BounceProcessor $bounces)
    {
        //
    }

    /**
     * Postmark: basic auth, the secret as the password.
     */
    public function postmark(Request $request): JsonResponse
    {
        abort_unless($this->secret() !== '' && hash_equals($this->secret(), (string) $request->getPassword()), 401);

        return $this->handled('postmark', $this->bounces->postmark($request->all()));
    }

    /**
     * Mailgun: HMAC-SHA256 of timestamp.token with the webhook signing key.
     */
    public function mailgun(Request $request): JsonResponse
    {
        $timestamp = (string) $request->input('signature.timestamp');
        $token = (string) $request->input('signature.token');
        $signature = (string) $request->input('signature.signature');

        $valid = $this->secret() !== ''
            && ctype_digit($timestamp)
            && abs(time() - (int) $timestamp) <= (int) config('notifications.webhooks.tolerance_seconds', 300)
            && hash_equals(hash_hmac('sha256', $timestamp.$token, $this->secret()), $signature);

        abort_unless($valid, 401);

        $data = $request->input('event-data');

        return $this->handled('mailgun', $this->bounces->mailgun(is_array($data) ? $data : []));
    }

    private function handled(string $provider, string $result): JsonResponse
    {
        Log::info("Mail webhook from {$provider}: {$result}");

        return response()->json(['status' => $result]);
    }

    private function secret(): string
    {
        return (string) config('notifications.webhooks.secret');
    }
}
