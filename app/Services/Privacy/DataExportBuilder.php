<?php

namespace App\Services\Privacy;

use App\Models\CookieConsent;
use App\Models\EmailLog;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\GuardianConsent;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\TermsAcceptance;
use App\Models\Upload;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

/**
 * Everything we hold about a user, as JSON files in a ZIP (GDPR art. 15/20).
 * Original images are not copied into the ZIP: images.json has download links
 * valid for 7 days (PrivacyRequest::EXPORT_DAYS).
 */
class DataExportBuilder
{
    /**
     * Write the ZIP to $path (a local file) and return the file names in it.
     *
     * @return list<string>
     */
    public function build(User $user, string $path, CarbonInterface $linksExpireAt): array
    {
        $files = [
            'README.txt' => $this->readme($user, $linksExpireAt),
            'profile.json' => $this->json($this->profile($user)),
            'entries.json' => $this->json($this->entries($user)),
            'orders.json' => $this->json($this->orders($user)),
            'consents.json' => $this->json($this->consents($user)),
            'emails.json' => $this->json($this->emails($user)),
            'images.json' => $this->json($this->images($user, $linksExpireAt)),
        ];

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();

        return array_keys($files);
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(User $user): array
    {
        $user->loadMissing('profile');
        $profile = $user->profile;

        return [
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $this->date($user->email_verified_at),
                'country' => $user->country,
                'created_at' => $this->date($user->created_at),
                'two_factor_enabled' => $user->hasConfirmedTwoFactor(),
                'roles' => $user->getRoleNames()->values()->all(),
                'notification_preferences' => $user->notificationPreferences(),
                'signed_in_with' => $user->socialAccounts()->pluck('provider')->all(),
            ],
            'profile' => $profile === null ? null : [
                'display_name' => $profile->display_name,
                'city' => $profile->city,
                'bio' => $profile->bio,
                'website' => $profile->website,
                'instagram' => $profile->instagram,
                'date_of_birth' => $profile->date_of_birth?->toDateString(),
                'phone' => $profile->phone,
            ],
            // How the account found us (first visit, with analytics consent; Phase 23).
            'first_visit' => ($attribution = $user->attribution()->first()) === null ? null : [
                'source' => $attribution->source,
                'medium' => $attribution->medium,
                'campaign' => $attribution->campaign,
                'referrer' => $attribution->referrer_host,
                'landing_page' => $attribution->landing_path,
                'at' => $this->date($attribution->first_seen_at),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(User $user): array
    {
        return Entry::withTrashed()->where('user_id', $user->id)->with(['category', 'edition', 'images.upload'])->orderBy('id')->get()
            ->map(fn (Entry $entry) => [
                'code' => $entry->code,
                'edition' => $entry->edition->name,
                'category' => (string) $entry->category->name,
                'title' => $entry->title,
                'statement' => $entry->statement,
                'status' => $entry->status->value,
                'ai_declaration' => $entry->ai_declaration->value,
                'submitted_at' => $this->date($entry->submitted_at),
                'withdrawn_at' => $this->date($entry->withdrawn_at),
                'moderation_reason' => $entry->rejection_reason,
                'created_at' => $this->date($entry->created_at),
                'deleted_at' => $this->date($entry->deleted_at),
                'images' => $entry->images->map(fn (EntryImage $image) => [
                    'position' => $image->position,
                    'file_name' => $image->upload?->original_name,
                    'width' => $image->upload?->width,
                    'height' => $image->upload?->height,
                    'metadata' => collect((array) ($image->upload->meta ?? []))->except(['derivatives', 'duplicate_count'])->all(),
                ])->all(),
            ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function orders(User $user): array
    {
        return Order::query()->where('user_id', $user->id)->with(['items.entry', 'payments', 'refunds', 'invoices', 'coupon'])->orderBy('id')->get()
            ->map(fn (Order $order) => [
                'number' => $order->number,
                'status' => $order->status->value,
                'currency' => $order->currency,
                'subtotal' => (int) $order->subtotal,
                'discount' => (int) $order->discount,
                'total' => (int) $order->total,
                'amounts_are' => 'minor units (cents / poisha)',
                'coupon' => $order->coupon?->code,
                'created_at' => $this->date($order->created_at),
                'paid_at' => $this->date($order->paid_at),
                'entries' => $order->items->map(fn (OrderItem $item) => ['code' => $item->entry?->code, 'fee' => (int) $item->amount])->all(),
                'payments' => $order->payments->map(fn (Payment $payment) => [
                    'gateway' => $payment->gateway,
                    'transaction_id' => $payment->gateway_transaction_id,
                    'amount' => (int) $payment->amount,
                    'status' => $payment->status->value,
                    'date' => $this->date($payment->created_at),
                ])->all(),
                'refunds' => $order->refunds->map(fn (Refund $refund) => [
                    'amount' => (int) $refund->amount,
                    'reason' => $refund->reason,
                    'status' => $refund->status->value,
                    'processed_at' => $this->date($refund->processed_at),
                ])->all(),
                'invoices' => $order->invoices->pluck('number')->all(),
            ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function consents(User $user): array
    {
        return [
            'terms' => TermsAcceptance::query()->where('user_id', $user->id)->with('termsVersion')->orderBy('accepted_at')->get()
                ->map(fn (TermsAcceptance $acceptance) => [
                    'document' => $acceptance->termsVersion->type->value,
                    'version' => $acceptance->termsVersion->version,
                    'accepted_at' => $this->date($acceptance->accepted_at),
                    'ip' => $acceptance->ip,
                ])->all(),
            'cookies' => CookieConsent::query()->where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (CookieConsent $consent) => ['categories' => $consent->categories, 'date' => $this->date($consent->created_at)])->all(),
            'guardian' => GuardianConsent::query()->where('user_id', $user->id)->with('edition')->get()
                ->map(fn (GuardianConsent $consent) => [
                    'edition' => $consent->edition->name,
                    'guardian_name' => $consent->guardian_name,
                    'guardian_email' => $consent->guardian_email,
                    'requested_at' => $this->date($consent->requested_at),
                    'confirmed_at' => $this->date($consent->confirmed_at),
                ])->all(),
            'newsletter' => NewsletterSubscriber::query()->where('email', $user->email)->get(['confirmed_at', 'unsubscribed_at'])
                ->map(fn (NewsletterSubscriber $s) => ['confirmed_at' => $this->date($s->confirmed_at), 'unsubscribed_at' => $this->date($s->unsubscribed_at)])->all(),
            'notify_me' => NotifyRequest::query()->where('email', $user->email)->get(['confirmed_at'])
                ->map(fn (NotifyRequest $r) => ['confirmed_at' => $this->date($r->confirmed_at)])->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function emails(User $user): array
    {
        return EmailLog::query()->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('email', $user->email))->orderBy('id')->get()
            ->map(fn (EmailLog $log) => [
                'subject' => $log->subject,
                'type' => $log->template_key,
                'status' => $log->status->value,
                'date' => $this->date($log->created_at),
            ])->all();
    }

    /**
     * Download links for the original files (short-lived signed URLs).
     *
     * @return list<array<string, mixed>>
     */
    public function images(User $user, CarbonInterface $expiresAt): array
    {
        return Upload::query()->where('user_id', $user->id)->with('entryImage.entry')->orderBy('created_at')->get()
            ->map(fn (Upload $upload) => [
                'file_name' => $upload->original_name,
                'entry' => $upload->entryImage?->entry?->code,
                'uploaded_at' => $this->date($upload->created_at),
                'status' => $upload->status->value,
                'download_url' => $upload->original_purged_at === null ? $this->signedUrl($upload, $expiresAt) : null,
                'note' => $upload->original_purged_at !== null ? 'The original file was deleted under our retention policy.' : null,
                'link_expires_at' => $this->date($expiresAt),
            ])->all();
    }

    private function signedUrl(Upload $upload, CarbonInterface $expiresAt): ?string
    {
        try {
            return Storage::disk($upload->disk)->temporaryUrl($upload->path, $expiresAt);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function readme(User $user, CarbonInterface $linksExpireAt): string
    {
        $site = (string) config('app.name');

        return <<<TXT
        Your data from {$site}
        Exported for {$user->email} on {$this->date(now())} (UTC)

        profile.json   your account and profile
        entries.json   every entry you created, with image details (EXIF, never GPS coordinates)
        orders.json    orders, payments, refunds and invoice numbers (amounts in minor units)
        consents.json  accepted terms, cookie choices, parental consent, email lists
        emails.json    emails we sent you
        images.json    links to download your original photos, valid until {$this->date($linksExpireAt)} (UTC)

        Invoices can be downloaded from your account (Payments).
        TXT;
    }

    private function json(mixed $data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * ISO 8601 UTC; accepts raw database strings as well as Carbon instances.
     */
    private function date(CarbonInterface|string|null $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        return ($date instanceof CarbonInterface ? $date->copy() : CarbonImmutable::parse($date))->utc()->toIso8601ZuluString();
    }
}
