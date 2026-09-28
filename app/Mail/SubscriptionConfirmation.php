<?php

namespace App\Mail;

/**
 * Double opt-in confirmation for the notify-me list ("notify") or the newsletter.
 */
class SubscriptionConfirmation extends TemplateMailable
{
    public function __construct(public string $kind, public string $confirmUrl)
    {
        parent::__construct();
    }

    public function templateKey(): string
    {
        return $this->kind === 'notify' ? 'subscription.notify_confirm' : 'subscription.newsletter_confirm';
    }

    public function variables(): array
    {
        return ['confirm_url' => $this->confirmUrl];
    }
}
