<?php

namespace App\Actions\Emails;

use App\Models\EmailTemplate;
use App\Services\Mail\TemplateCatalog;

/**
 * Restores the built-in text of a template in every locale.
 */
class ResetEmailTemplate
{
    public function __construct(private readonly TemplateCatalog $catalog)
    {
        //
    }

    public function handle(EmailTemplate $template): void
    {
        $definition = $this->catalog->get($template->key);
        $default = (string) array_key_first(config('contest.locales'));

        $template->replaceTranslations('subject', [$default => $definition->subject]);
        $template->replaceTranslations('body', [$default => $definition->body]);
        $template->save();
    }
}
