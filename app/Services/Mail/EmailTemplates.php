<?php

namespace App\Services\Mail;

use App\Data\RenderedEmail;
use App\Enums\EmailCategory;
use App\Models\EmailTemplate;
use App\Settings\GeneralSettings;

/**
 * Looks up a template (database first, built-in text as the fallback) and
 * renders it in the current locale.
 */
class EmailTemplates
{
    public function __construct(
        private readonly TemplateCatalog $catalog,
        private readonly TemplateRenderer $renderer,
    ) {
        //
    }

    public function find(string $key): ?EmailTemplate
    {
        return EmailTemplate::query()->where('key', $key)->first();
    }

    public function category(string $key): EmailCategory
    {
        return $this->find($key)->category ?? $this->catalog->get($key)->category;
    }

    /**
     * Inactive templates are not sent (transactional ones cannot be switched off).
     */
    public function isActive(string $key): bool
    {
        $template = $this->find($key);

        return $template === null || $template->is_active || $template->category->isTransactional();
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    public function render(string $key, array $variables, ?string $locale = null): RenderedEmail
    {
        [$subject, $body] = $this->source($key, $locale ?? app()->getLocale());

        return $this->renderer->render($subject, $body, $this->globals() + $variables);
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    public function renderSource(string $subject, string $body, array $variables): RenderedEmail
    {
        return $this->renderer->render($subject, $body, $this->globals() + $variables);
    }

    /**
     * Subject and body in the locale, falling back to the default locale and
     * then to the built-in text.
     *
     * @return array{string, string}
     */
    public function source(string $key, string $locale): array
    {
        $definition = $this->catalog->get($key);
        $template = $this->find($key);

        if ($template === null) {
            return [$definition->subject, $definition->body];
        }

        $subject = $template->getTranslation('subject', $locale);
        $body = $template->getTranslation('body', $locale);

        return [
            filled($subject) ? $subject : $definition->subject,
            filled($body) ? $body : $definition->body,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function globals(): array
    {
        $settings = app(GeneralSettings::class);

        return [
            'site_name' => $settings->site_name,
            'site_url' => url('/'),
            'support_email' => $settings->support_email,
        ];
    }
}
