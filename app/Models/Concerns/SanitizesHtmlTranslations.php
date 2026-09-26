<?php

namespace App\Models\Concerns;

use App\Services\HtmlSanitizer;
use Illuminate\Database\Eloquent\Model;

/**
 * Sanitizes every locale of the translatable HTML attributes listed in
 * `sanitizedHtmlAttributes()` whenever the model is saved.
 *
 * @mixin Model
 */
trait SanitizesHtmlTranslations
{
    /**
     * @return list<string>
     */
    abstract protected function sanitizedHtmlAttributes(): array;

    protected static function bootSanitizesHtmlTranslations(): void
    {
        static::saving(function (Model $model) {
            /** @var Model&self $model */
            $sanitizer = app(HtmlSanitizer::class);

            foreach ($model->sanitizedHtmlAttributes() as $attribute) {
                if ($model->isDirty($attribute)) {
                    $model->setTranslations($attribute, array_filter(array_map(
                        fn ($html) => $sanitizer->sanitize(is_string($html) ? $html : null),
                        $model->getTranslations($attribute),
                    )));
                }
            }
        });
    }
}
