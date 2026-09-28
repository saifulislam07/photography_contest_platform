<?php

namespace App\Mail;

use App\Data\RenderedEmail;
use App\Services\Mail\EmailTemplates;
use Illuminate\Mail\Mailables\Headers;

/**
 * Any template with ready-made variables: reminders, announcements, admin
 * previews and test sends, and the Phase 17/18 emails (verification, results).
 */
class TemplateMail extends TemplateMailable
{
    /** Unsaved subject and body from the admin editor. */
    public ?string $draftSubject = null;

    public ?string $draftBody = null;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public string $key, public array $data = [])
    {
        parent::__construct();
    }

    /**
     * Render the given text instead of the stored template (preview / test send).
     */
    public function asDraft(string $subject, string $body): static
    {
        $this->draftSubject = $subject;
        $this->draftBody = $body;

        return $this;
    }

    public function templateKey(): string
    {
        return $this->key;
    }

    public function variables(): array
    {
        return $this->data;
    }

    public function rendered(): RenderedEmail
    {
        if ($this->draftBody === null) {
            return parent::rendered();
        }

        return app(EmailTemplates::class)->renderSource((string) $this->draftSubject, $this->draftBody, $this->data);
    }

    /**
     * A test send is not a real email of its category: no opt-out or
     * switched-off checks, and no List-Unsubscribe.
     */
    public function headers(): Headers
    {
        return $this->draftBody === null ? parent::headers() : new Headers(text: ['X-Email-Test' => '1']);
    }
}
