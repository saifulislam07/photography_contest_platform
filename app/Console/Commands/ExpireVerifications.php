<?php

namespace App\Console\Commands;

use App\Enums\VerificationStatus;
use App\Models\VerificationRequest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Hourly: verification requests still waiting after their due date become
 * "expired" — flagged for an admin to decide (nothing is disqualified automatically).
 */
#[Signature('verification:expire')]
#[Description('Flag verification requests past their due date (scheduled hourly)')]
class ExpireVerifications extends Command
{
    public function handle(): int
    {
        $expired = 0;

        VerificationRequest::query()->where('status', VerificationStatus::Requested)->where('due_at', '<=', now())->get()
            ->each(function (VerificationRequest $request) use (&$expired) {
                $request->update(['status' => VerificationStatus::Expired]);
                $expired++;
            });

        $this->info("Verification requests expired: {$expired}.");

        return self::SUCCESS;
    }
}
