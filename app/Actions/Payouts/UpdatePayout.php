<?php

namespace App\Actions\Payouts;

use App\Enums\PayoutStatus;
use App\Mail\TemplateMail;
use App\Models\PrizePayout;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Finance moves a payout along (processing → paid, or failed with a note). The
 * winner is emailed whenever the status changes.
 */
class UpdatePayout
{
    /**
     * @throws ValidationException
     */
    public function handle(PrizePayout $payout, PayoutStatus $status, ?string $reference, ?string $notes, User $actor): PrizePayout
    {
        if (in_array($status, [PayoutStatus::Processing, PayoutStatus::Paid], true) && $payout->details === null) {
            throw ValidationException::withMessages(['status' => __('The winner has not sent their payment details yet.')]);
        }

        if ($status === PayoutStatus::Paid && blank($reference)) {
            throw ValidationException::withMessages(['reference' => __('Add the transfer reference.')]);
        }

        $changed = $payout->status !== $status;

        $payout->forceFill([
            'status' => $status,
            'reference' => filled($reference) ? trim((string) $reference) : $payout->reference,
            'notes' => $notes,
            'paid_at' => $status === PayoutStatus::Paid ? ($payout->paid_at ?? now()) : null,
            'updated_by' => $actor->id,
        ])->save();

        if ($changed) {
            $payout->loadMissing(['user', 'award.prize', 'award.entry']);

            Mail::to($payout->user)->queue(new TemplateMail('payout.status', [
                'name' => $payout->user->name,
                'prize' => $payout->award->title(),
                'amount' => $payout->money()->format(),
                'status' => __($status->label()),
                'reference' => (string) $payout->reference,
                'message' => $status === PayoutStatus::Failed ? (string) $notes : '',
                'payout_url' => route('account.payouts.show', $payout),
            ]));
        }

        return $payout;
    }
}
