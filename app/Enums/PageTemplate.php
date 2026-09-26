<?php

namespace App\Enums;

enum PageTemplate: string
{
    case Default = 'default';
    case Legal = 'legal';
    case Landing = 'landing';

    public function label(): string
    {
        return match ($this) {
            self::Default => 'Default',
            self::Legal => 'Legal (terms, privacy…)',
            self::Landing => 'Landing',
        };
    }
}
