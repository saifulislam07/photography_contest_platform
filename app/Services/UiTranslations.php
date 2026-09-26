<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

/**
 * UI strings for the Vue app, from lang/{locale}.json (keys are the English
 * text, as with Laravel's __()). Missing keys fall back to the key itself.
 */
class UiTranslations
{
    /** @var array<string, array<string, string>> */
    private array $loaded = [];

    /**
     * @return array<string, string>
     */
    public function for(string $locale): array
    {
        if (! isset($this->loaded[$locale])) {
            $path = lang_path("{$locale}.json");
            $decoded = File::exists($path) ? json_decode((string) File::get($path), true) : [];

            $this->loaded[$locale] = is_array($decoded) ? $decoded : [];
        }

        return $this->loaded[$locale];
    }
}
