<?php

namespace App\Console\Commands;

use App\Actions\Privacy\EraseUser;
use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Mail\TemplateMail;
use App\Models\PrivacyRequest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Hourly: carry out account deletions whose grace period is over, and remove
 * data export files past their download window.
 */
#[Signature('privacy:process')]
#[Description('Execute due account deletions and expire old data exports (scheduled hourly)')]
class ProcessPrivacyRequests extends Command
{
    public function handle(EraseUser $erase): int
    {
        $deleted = 0;

        PrivacyRequest::query()->openDeletion()->where('scheduled_for', '<=', now())->with('user')->get()
            ->each(function (PrivacyRequest $request) use ($erase, &$deleted) {
                $user = $request->user;

                if ($user === null) {
                    $request->forceFill(['status' => PrivacyRequestStatus::Completed, 'completed_at' => now()])->save();

                    return;
                }

                $email = $user->email;
                $name = $user->name;

                try {
                    $outcome = $erase->handle($user);
                } catch (Throwable $e) {
                    report($e);
                    $request->forceFill(['status' => PrivacyRequestStatus::Failed, 'error' => mb_substr($e->getMessage(), 0, 500)])->save();

                    return;
                }

                $request->forceFill(['status' => PrivacyRequestStatus::Completed, 'outcome' => $outcome, 'completed_at' => now()])->save();

                // The address is gone from our records; this last message goes straight to it.
                Mail::to($email)->queue(new TemplateMail('privacy.deletion_completed', [
                    'name' => $name,
                    'kept_records' => $outcome === 'anonymized'
                        ? __('Because you paid entry fees, we keep your orders, invoices and submitted entries without your name or contact details, as our privacy policy explains.')
                        : __('Nothing about you is kept.'),
                ]));

                $deleted++;
            });

        $expired = 0;

        PrivacyRequest::query()
            ->where('type', PrivacyRequestType::Export)->where('status', PrivacyRequestStatus::Ready)
            ->where('expires_at', '<=', now())->get()
            ->each(function (PrivacyRequest $request) use (&$expired) {
                if ($request->path !== null) {
                    Storage::disk((string) $request->disk)->delete($request->path);
                }

                $request->forceFill(['status' => PrivacyRequestStatus::Expired, 'path' => null])->save();
                $expired++;
            });

        $this->info("Deletions carried out: {$deleted}; exports expired: {$expired}.");

        return self::SUCCESS;
    }
}
