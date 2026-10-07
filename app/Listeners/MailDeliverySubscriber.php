<?php

namespace App\Listeners;

use App\Enums\EmailCategory;
use App\Enums\EmailStatus;
use App\Mail\CampaignMail;
use App\Mail\TemplateMailable;
use App\Models\EmailLog;
use App\Models\EmailSuppression;
use App\Models\User;
use App\Services\Mail\EmailTemplates;
use App\Services\Mail\Unsubscribe;
use Illuminate\Events\Dispatcher;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

/**
 * The last gate before any email leaves, whoever queued it:
 *
 * - suppressed addresses (hard bounce, spam complaint, admin block) get nothing;
 * - switched-off templates are not sent;
 * - optional categories honour the recipient's notification preferences.
 *
 * Returning false from MessageSending cancels the send. Every outcome is
 * written to email_logs.
 */
class MailDeliverySubscriber
{
    public function __construct(
        private readonly EmailTemplates $templates,
        private readonly Unsubscribe $unsubscribe,
    ) {
        //
    }

    public function onSending(MessageSending $event): ?bool
    {
        $message = $event->message;
        $email = $this->recipient($message);

        if ($email === null) {
            return null;
        }

        $key = $this->header($message, TemplateMailable::HEADER_TEMPLATE);
        $category = EmailCategory::tryFrom((string) $this->header($message, TemplateMailable::HEADER_CATEGORY));

        $blocked = match (true) {
            EmailSuppression::isSuppressed($email) => EmailStatus::Suppressed,
            $key !== null && ! $this->templates->isActive($key) => EmailStatus::Disabled,
            $category !== null && $this->unsubscribe->isOptedOut($email, $category) => EmailStatus::OptedOut,
            default => null,
        };

        if ($blocked === null) {
            return null;
        }

        $this->log($email, $key, $category, $message->getSubject(), $blocked, campaignId: $this->campaign($message));

        return false;
    }

    public function onSent(MessageSent $event): void
    {
        $message = $event->message;
        $email = $this->recipient($message);

        if ($email === null) {
            return;
        }

        $this->log(
            $email,
            $this->header($message, TemplateMailable::HEADER_TEMPLATE),
            EmailCategory::tryFrom((string) $this->header($message, TemplateMailable::HEADER_CATEGORY)),
            $message->getSubject(),
            EmailStatus::Sent,
            // Postmark and Mailgun transports replace the id with the provider's own.
            trim($event->sent->getMessageId(), '<>'),
            $this->campaign($message),
        );
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            MessageSending::class => 'onSending',
            MessageSent::class => 'onSent',
        ];
    }

    private function recipient(Email $message): ?string
    {
        $to = $message->getTo()[0] ?? null;

        return $to === null ? null : Str::lower($to->getAddress());
    }

    private function header(Email $message, string $name): ?string
    {
        return $message->getHeaders()->get($name)?->getBodyAsString();
    }

    /**
     * The newsletter campaign an email belongs to (Phase 24), for its delivery stats.
     */
    private function campaign(Email $message): ?int
    {
        $id = (int) $this->header($message, CampaignMail::HEADER_CAMPAIGN);

        return $id > 0 ? $id : null;
    }

    private function log(string $email, ?string $key, ?EmailCategory $category, ?string $subject, EmailStatus $status, ?string $providerId = null, ?int $campaignId = null): void
    {
        EmailLog::query()->create([
            'user_id' => User::query()->where('email', $email)->value('id'),
            'email' => $email,
            'template_key' => $key,
            'campaign_id' => $campaignId,
            'category' => $category,
            'subject' => $subject !== null ? Str::limit($subject, 250) : null,
            'status' => $status,
            'provider_message_id' => $providerId ?: null,
            'sent_at' => $status === EmailStatus::Sent ? now() : null,
        ]);
    }
}
