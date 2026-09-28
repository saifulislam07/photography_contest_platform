<?php

namespace App\Services\Mail;

use App\Enums\EmailStatus;
use App\Models\EmailLog;
use App\Models\EmailSuppression;
use Illuminate\Support\Arr;

/**
 * Turns provider bounce/complaint webhooks into suppressions and email log
 * updates. Soft bounces (mailbox full, greylisting) are logged but not suppressed.
 */
class BounceProcessor
{
    /** Postmark bounce types that mean the address will never work. */
    private const POSTMARK_PERMANENT = ['HardBounce', 'BadEmailAddress', 'ManuallyDeactivated', 'SpamNotification', 'Blocked'];

    /**
     * @param  array<string, mixed>  $payload
     * @return string what happened, for the response and the logs
     */
    public function postmark(array $payload): string
    {
        $type = (string) ($payload['RecordType'] ?? '');
        $email = (string) ($payload['Email'] ?? $payload['Recipient'] ?? '');
        $messageId = (string) ($payload['MessageID'] ?? '');

        return match (true) {
            $email === '' => 'ignored',
            $type === 'SpamComplaint' => $this->record('postmark', $email, $messageId, EmailStatus::Complained, 'complaint', 'Spam complaint'),
            $type === 'Bounce' => $this->record(
                'postmark', $email, $messageId, EmailStatus::Bounced,
                in_array($payload['Type'] ?? null, self::POSTMARK_PERMANENT, true) ? 'bounce' : null,
                (string) ($payload['Description'] ?? $payload['Type'] ?? 'Bounce'),
            ),
            default => 'ignored',
        };
    }

    /**
     * @param  array<string, mixed>  $payload  Mailgun "event-data"
     */
    public function mailgun(array $payload): string
    {
        $event = (string) Arr::get($payload, 'event', '');
        $email = (string) Arr::get($payload, 'recipient', '');
        $messageId = (string) Arr::get($payload, 'message.headers.message-id', '');

        return match (true) {
            $email === '' => 'ignored',
            $event === 'complained' => $this->record('mailgun', $email, $messageId, EmailStatus::Complained, 'complaint', 'Spam complaint'),
            $event === 'failed' => $this->record(
                'mailgun', $email, $messageId, EmailStatus::Bounced,
                Arr::get($payload, 'severity') === 'permanent' ? 'bounce' : null,
                (string) (Arr::get($payload, 'delivery-status.description') ?: Arr::get($payload, 'reason', 'Delivery failed')),
            ),
            default => 'ignored',
        };
    }

    private function record(string $provider, string $email, string $messageId, EmailStatus $status, ?string $suppressReason, string $details): string
    {
        if ($messageId !== '') {
            EmailLog::query()
                ->where('provider_message_id', trim($messageId, '<>'))
                ->update(['status' => $status, 'error' => mb_substr($details, 0, 250)]);
        }

        if ($suppressReason === null) {
            return 'logged';
        }

        EmailSuppression::suppress($email, $suppressReason, $provider, $details);

        return 'suppressed';
    }
}
