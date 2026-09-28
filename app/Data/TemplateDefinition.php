<?php

namespace App\Data;

use App\Enums\EmailCategory;

/**
 * The built-in version of an email template: what gets seeded and what
 * "Reset to default" restores.
 */
final readonly class TemplateDefinition
{
    /**
     * @param  array<string, string>  $variables  name => sample value for previews
     */
    public function __construct(
        public string $key,
        public EmailCategory $category,
        public string $name,
        public string $description,
        public array $variables,
        public string $subject,
        public string $body,
    ) {
        //
    }
}
