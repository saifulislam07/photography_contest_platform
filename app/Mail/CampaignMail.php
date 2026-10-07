<?php

namespace App\Mail;

use App\Data\RenderedEmail;
use App\Enums\EmailCategory;
use App\Models\Campaign;
use App\Services\Mail\EmailTemplates;
use App\Services\Mail\Unsubscribe;
use Illuminate\Mail\Mailables\Headers;

/**
 * One newsletter campaign email (Phase 24). The subject and Markdown body come from the
 * campaign, rendered like any template (same safe renderer and branded layout); the
 * "marketing.campaign" template only gives it the Marketing category, so opt-outs,
 * suppression and the one-click unsubscribe apply. The X-Campaign-Id header lets
 * App\Listeners\MailDeliverySubscriber count the outcome per campaign.
 */
class CampaignMail extends TemplateMailable
{
    public const TEMPLATE = 'marketing.campaign';

    public const HEADER_CAMPAIGN = 'X-Campaign-Id';

    /** Variables a campaign may use besides the global ones. */
    public const VARIABLES = ['name'];

    /**
     * @param  array<string, string>  $data  e.g. ['name' => 'Ayesha']
     */
    public function __construct(
        public Campaign $campaign,
        public array $data = [],
        public bool $test = false,
    ) {
        parent::__construct();
    }

    public function templateKey(): string
    {
        return self::TEMPLATE;
    }

    public function variables(): array
    {
        return $this->data + ['name' => __('there')];
    }

    public function category(): EmailCategory
    {
        return EmailCategory::Marketing;
    }

    public function rendered(): RenderedEmail
    {
        $variables = $this->variables();

        if (($url = $this->unsubscribeUrl()) !== null) {
            $variables['unsubscribe_url'] = $url;
        }

        $subject = ($this->test ? '[Test] ' : '').$this->campaign->subject;

        return app(EmailTemplates::class)->renderSource($subject, $this->campaign->body, $variables);
    }

    /**
     * A test send skips the opt-out checks and is not counted; a real one carries its campaign id.
     */
    public function headers(): Headers
    {
        if ($this->test) {
            return new Headers(text: ['X-Email-Test' => '1']);
        }

        $headers = parent::headers();
        $headers->text[self::HEADER_CAMPAIGN] = (string) $this->campaign->id;

        return $headers;
    }

    protected function unsubscribeUrl(): ?string
    {
        $email = $this->recipientEmail();

        return $email === null ? null : app(Unsubscribe::class)->url($email, EmailCategory::Marketing, $this->test ? null : $this->campaign->id);
    }
}
