<?php

namespace App\Mail;

use App\Data\RenderedEmail;
use App\Enums\EmailCategory;
use App\Enums\SponsorPlacement;
use App\Services\Mail\EmailTemplates;
use App\Services\Mail\Unsubscribe;
use App\Services\Sponsors\SponsorCounter;
use App\Services\Sponsors\SponsorDirectory;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;

/**
 * Base for every email: the text comes from an admin-editable template
 * (App\Models\EmailTemplate), rendered safely and wrapped in the branded layout.
 *
 * Queued on `mail` behind the `mail` rate limiter. Optional categories get a
 * one-click unsubscribe link and List-Unsubscribe headers; suppression and
 * opt-out are enforced at send time (App\Listeners\MailDeliverySubscriber).
 */
abstract class TemplateMailable extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const HEADER_TEMPLATE = 'X-Template-Key';

    public const HEADER_CATEGORY = 'X-Email-Category';

    /** Real failures (not rate-limit releases) before the job gives up. */
    public int $maxExceptions = 3;

    abstract public function templateKey(): string;

    /**
     * Template variables (the global ones are added automatically).
     *
     * @return array<string, mixed>
     */
    abstract public function variables(): array;

    public function __construct()
    {
        $this->onQueue('mail');
    }

    public function category(): EmailCategory
    {
        return app(EmailTemplates::class)->category($this->templateKey());
    }

    public function rendered(): RenderedEmail
    {
        $variables = $this->variables();

        if (($url = $this->unsubscribeUrl()) !== null) {
            $variables['unsubscribe_url'] = $url;
        }

        return app(EmailTemplates::class)->render($this->templateKey(), $variables);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->rendered()->subject);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.template', with: [
            'blocks' => $this->rendered()->blocks,
            'sponsors' => $this->sponsors(),
            'unsubscribeUrl' => $this->unsubscribeUrl(),
            'categoryLabel' => $this->category()->label(),
        ]);
    }

    /**
     * Sponsors shown under every email (placement "emails"); each send counts as an impression.
     *
     * @return list<array{name: string, logo: string|null, url: string}>
     */
    protected function sponsors(): array
    {
        $directory = app(SponsorDirectory::class);
        $editionId = current_edition()?->id;
        $sponsors = [];

        foreach ($directory->for(SponsorPlacement::Emails) as $sponsor) {
            if ($editionId !== null) {
                app(SponsorCounter::class)->record($sponsor['id'], $editionId, SponsorPlacement::Emails, SponsorCounter::IMPRESSIONS);
            }

            $sponsors[] = [
                'name' => $sponsor['name'],
                'logo' => $sponsor['logo'] !== null ? url($sponsor['logo']) : null,
                'url' => route('sponsors.go', [$sponsor['slug'], SponsorPlacement::Emails->value]),
            ];
        }

        return $sponsors;
    }

    public function headers(): Headers
    {
        $text = [
            self::HEADER_TEMPLATE => $this->templateKey(),
            self::HEADER_CATEGORY => $this->category()->value,
        ];

        if (($url = $this->unsubscribeUrl()) !== null) {
            // RFC 8058 one-click: mail clients POST to the URL without opening it.
            $text['List-Unsubscribe'] = '<'.$url.'>';
            $text['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
        }

        return new Headers(text: $text);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('mail')];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours((int) config('notifications.retry_for_hours', 12));
    }

    public function recipientEmail(): ?string
    {
        $address = $this->to[0]['address'] ?? null;

        return is_string($address) ? $address : null;
    }

    protected function unsubscribeUrl(): ?string
    {
        $category = $this->category();
        $email = $this->recipientEmail();

        return $category->isTransactional() || $email === null ? null : app(Unsubscribe::class)->url($email, $category);
    }
}
