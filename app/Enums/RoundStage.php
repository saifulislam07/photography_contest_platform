<?php

namespace App\Enums;

enum RoundStage: string
{
    case Screening = 'screening';
    case Longlist = 'longlist';
    case Shortlist = 'shortlist';
    case Final = 'final';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
