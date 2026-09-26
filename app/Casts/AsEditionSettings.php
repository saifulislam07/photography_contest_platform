<?php

namespace App\Casts;

use App\Data\EditionSettings;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<EditionSettings, EditionSettings|array<string, mixed>|null>
 */
class AsEditionSettings implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): EditionSettings
    {
        $data = is_string($value) ? json_decode($value, true) : null;

        return EditionSettings::fromArray(is_array($data) ? $data : []);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        $settings = match (true) {
            $value instanceof EditionSettings => $value,
            is_array($value) => EditionSettings::fromArray($value),
            default => new EditionSettings,
        };

        return (string) json_encode($settings->toArray());
    }
}
