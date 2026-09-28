<?php

namespace App\Enums;

enum PrivacyRequestType: string
{
    case Export = 'export';
    case Deletion = 'deletion';

    public function label(): string
    {
        return $this === self::Export ? 'Data export' : 'Account deletion';
    }
}
