<?php

namespace App\Actions\Privacy;

use App\Models\Cart;
use App\Models\Certificate;
use App\Models\ContactMessage;
use App\Models\CookieConsent;
use App\Models\EmailLog;
use App\Models\EmailSuppression;
use App\Models\Entry;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\Order;
use App\Models\PrivacyRequest;
use App\Models\PrizePayout;
use App\Models\ReminderSend;
use App\Models\Upload;
use App\Models\User;
use App\Services\Reports\FinanceReport;
use App\Services\Uploads\MultipartStorage;
use App\Services\Uploads\UploadFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Carries out an account deletion (docs/privacy-data-map.md):
 *
 * - No order ever took money → everything is deleted, including stored files.
 * - Otherwise the account is anonymised: personal data goes, while orders,
 *   payments, invoices and submitted entries (needed for accounting and for
 *   published results) are kept, attached to an anonymous user. Certificates
 *   lose the name and PDF; prize payouts lose the payment details.
 *
 * @return 'deleted'|'anonymized'
 */
class EraseUser
{
    public function __construct(
        private readonly UploadFiles $files,
        private readonly MultipartStorage $storage,
    ) {
        //
    }

    /**
     * @return 'deleted'|'anonymized'
     */
    public function handle(User $user): string
    {
        $email = $user->email;
        $keepsRecords = Order::query()->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereIn('status', FinanceReport::PAID_STATUSES)->orWhereNotNull('paid_at'))
            ->exists();

        // Personal data that goes in both cases.
        $this->deleteExportFiles($user);
        $user->loadMissing('profile');
        $user->profile?->delete(); // medialibrary removes the avatar files
        $user->socialAccounts()->delete();
        EmailLog::query()->where('user_id', $user->id)->orWhere('email', $email)->delete();
        EmailSuppression::query()->where('email', $email)->delete();
        ReminderSend::query()->where('email', $email)->delete();
        NewsletterSubscriber::query()->where('email', $email)->delete();
        NotifyRequest::query()->where('email', $email)->delete();
        ContactMessage::query()->where('user_id', $user->id)->orWhere('email', $email)->delete();

        // Certificates (Phase 18): the PDFs go; a kept certificate no longer names anyone.
        foreach (Certificate::query()->where('user_id', $user->id)->whereNotNull('pdf_path')->cursor() as $certificate) {
            Storage::disk($certificate->disk)->delete((string) $certificate->pdf_path);
        }
        Certificate::query()->where('user_id', $user->id)->update(['recipient_name' => 'Name withheld', 'pdf_path' => null]);
        // Prize payouts: the bank / wallet details go; amount, status and reference stay for accounting.
        PrizePayout::query()->where('user_id', $user->id)->update(['details' => null]);

        if (! $keepsRecords) {
            $this->deleteEverything($user);

            return 'deleted';
        }

        $this->anonymize($user);

        return 'anonymized';
    }

    private function deleteEverything(User $user): void
    {
        foreach (Upload::query()->where('user_id', $user->id)->cursor() as $upload) {
            $this->files->deleteAll($upload, $this->storage);
        }

        DB::transaction(function () use ($user) {
            // Unpaid orders only (the caller checked); payments and items cascade.
            Order::query()->where('user_id', $user->id)->delete();
            Entry::withTrashed()->where('user_id', $user->id)->forceDelete();
            $user->delete(); // uploads, carts, consents, terms acceptances cascade
        });
    }

    private function anonymize(User $user): void
    {
        DB::transaction(function () use ($user) {
            // Orders that never took money go first (their items would pin the entries).
            Order::query()->where('user_id', $user->id)->whereNull('paid_at')
                ->whereNotIn('status', FinanceReport::PAID_STATUSES)->delete();

            // Entries never submitted are not part of any result.
            Entry::withTrashed()->where('user_id', $user->id)->whereNull('submitted_at')
                ->whereDoesntHave('orderItems')->forceDelete();

            Cart::query()->where('user_id', $user->id)->delete();
            CookieConsent::query()->where('user_id', $user->id)->update(['user_id' => null]);
        });

        // Uploads no kept entry uses go with their files.
        $keptUploadIds = DB::table('entry_images')
            ->whereIn('entry_id', Entry::withTrashed()->where('user_id', $user->id)->select('id'))
            ->pluck('upload_id');

        foreach (Upload::query()->where('user_id', $user->id)->whereNotIn('id', $keptUploadIds)->cursor() as $upload) {
            $this->files->deleteAll($upload, $this->storage);
            $upload->delete();
        }

        $user->forceFill([
            'name' => 'Deleted user',
            'email' => "deleted-{$user->id}@deleted.invalid",
            'password' => Hash::make(Str::random(64)),
            'remember_token' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'notification_preferences' => array_map(fn () => false, User::NOTIFICATION_DEFAULTS),
            'blocked_at' => now(),
            'blocked_reason' => 'Account deleted at the user\'s request',
            'anonymized_at' => now(),
        ])->save();

        $user->syncRoles([]);
    }

    private function deleteExportFiles(User $user): void
    {
        PrivacyRequest::query()->where('user_id', $user->id)->whereNotNull('path')->get()
            ->each(function (PrivacyRequest $request) {
                Storage::disk((string) $request->disk)->delete((string) $request->path);
                $request->forceFill(['path' => null])->save();
            });
    }
}
