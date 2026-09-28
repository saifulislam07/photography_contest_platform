<?php

namespace App\Actions\Emails;

use App\Models\EmailTemplate;
use App\Services\Mail\TemplateCatalog;

/**
 * Adds missing templates from the catalog and refreshes their metadata
 * (category, description, variables). Text an admin edited is never touched.
 */
class SyncEmailTemplates
{
    public function __construct(private readonly TemplateCatalog $catalog)
    {
        //
    }

    /**
     * @return int number of templates created
     */
    public function handle(): int
    {
        $locale = (string) array_key_first(config('contest.locales'));
        $created = 0;

        foreach ($this->catalog->all() as $definition) {
            $template = EmailTemplate::query()->firstOrNew(['key' => $definition->key]);

            if (! $template->exists) {
                $template->setTranslation('subject', $locale, $definition->subject);
                $template->setTranslation('body', $locale, $definition->body);
                $template->is_active = true;
                $created++;
            }

            $template->fill([
                'category' => $definition->category,
                'description' => $definition->description,
                'available_variables' => $definition->variables,
            ])->save();
        }

        return $created;
    }
}
