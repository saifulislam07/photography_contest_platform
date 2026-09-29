<?php

namespace App\Actions\Payouts;

use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use App\Models\PrizePayout;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * The winner tells us how to pay them. Details are stored encrypted and can be
 * changed until finance starts the payment (or after it failed).
 */
class SubmitPayoutDetails
{
    /**
     * @param  array<string, string|null>  $details  validated against $method->fields()
     *
     * @throws ValidationException
     */
    public function handle(PrizePayout $payout, User $user, PayoutMethod $method, array $details): PrizePayout
    {
        abort_unless($payout->user_id === $user->id, 404);

        if (! $payout->status->acceptsDetails()) {
            throw ValidationException::withMessages(['method' => __('The payment is already under way. Contact us to change the details.')]);
        }

        $clean = [];
        foreach (array_keys($method->fields()) as $field) {
            if (filled($details[$field] ?? null)) {
                $clean[$field] = trim((string) $details[$field]);
            }
        }

        $payout->forceFill([
            'method' => $method,
            'details' => $clean,
            'details_submitted_at' => now(),
            'status' => PayoutStatus::DetailsReceived,
        ])->save();

        return $payout;
    }
}
