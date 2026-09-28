<?php

namespace App\Jobs;

use App\Enums\PrivacyRequestStatus;
use App\Mail\TemplateMail;
use App\Models\PrivacyRequest;
use App\Services\Privacy\DataExportBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Builds a user's data export ZIP on the queue and emails a download link
 * (valid PrivacyRequest::EXPORT_DAYS days).
 */
class BuildDataExport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(public readonly PrivacyRequest $privacyRequest)
    {
        $this->onQueue('exports');
    }

    public function handle(DataExportBuilder $builder): void
    {
        $request = $this->privacyRequest->loadMissing('user');
        $user = $request->user;

        if ($user === null) {
            $request->forceFill(['status' => PrivacyRequestStatus::Failed, 'error' => 'The account no longer exists.'])->save();

            return;
        }

        $request->forceFill(['status' => PrivacyRequestStatus::Processing])->save();
        $expiresAt = now()->addDays(PrivacyRequest::EXPORT_DAYS);
        $temp = (string) tempnam(sys_get_temp_dir(), 'privacy');

        try {
            $builder->build($user, $temp, $expiresAt);

            $path = "privacy/export-{$request->id}-".bin2hex(random_bytes(8)).'.zip';
            $stream = fopen($temp, 'r');
            Storage::disk(PrivacyRequest::DISK)->put($path, $stream);
            is_resource($stream) && fclose($stream);
        } finally {
            @unlink($temp);
        }

        $request->forceFill([
            'status' => PrivacyRequestStatus::Ready,
            'disk' => PrivacyRequest::DISK,
            'path' => $path,
            'expires_at' => $expiresAt,
            'completed_at' => now(),
        ])->save();

        Mail::to($user)->queue(new TemplateMail('privacy.export_ready', [
            'name' => $user->name,
            'download_url' => route('account.privacy.download', $request),
            'expires_at' => $expiresAt->toFormattedDateString(),
        ]));
    }

    public function failed(Throwable $e): void
    {
        $this->privacyRequest->forceFill(['status' => PrivacyRequestStatus::Failed, 'error' => mb_substr($e->getMessage(), 0, 500)])->save();
    }
}
