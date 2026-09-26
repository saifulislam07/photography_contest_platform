<?php

namespace App\Mail;

use App\Settings\GeneralSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Double opt-in confirmation for the notify-me list ("notify") or the newsletter.
 * Phase 12 turns this into an admin-editable template.
 */
class SubscriptionConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $kind, public string $confirmUrl)
    {
        $this->onQueue('mail');
    }

    public function envelope(): Envelope
    {
        $site = app(GeneralSettings::class)->site_name;

        return new Envelope(subject: $this->kind === 'notify'
            ? __('Confirm your :site notification', ['site' => $site])
            : __('Confirm your :site newsletter subscription', ['site' => $site]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.subscription-confirmation', with: [
            'site' => app(GeneralSettings::class)->site_name,
        ]);
    }
}
