<?php

namespace App\Enums;

/**
 * How generative/AI tools were used in an entry. Only `none` is allowed unless
 * the category allows AI-assisted work.
 */
enum AiDeclaration: string
{
    case None = 'none';
    case AiAssistedEditing = 'ai_assisted_editing';
    case Generative = 'generative';

    public function label(): string
    {
        return match ($this) {
            self::None => 'No AI tools were used',
            self::AiAssistedEditing => 'AI-assisted editing (e.g. noise reduction, masking)',
            self::Generative => 'Generative AI created or replaced parts of the image',
        };
    }

    /**
     * @return list<self>
     */
    public static function allowedFor(bool $categoryAllowsAi): array
    {
        return $categoryAllowsAi ? self::cases() : [self::None];
    }
}
