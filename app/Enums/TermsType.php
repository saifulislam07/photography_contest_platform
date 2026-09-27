<?php

namespace App\Enums;

enum TermsType: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';
    case Rules = 'rules';

    public function label(): string
    {
        return match ($this) {
            self::Terms => 'Terms and Conditions',
            self::Privacy => 'Privacy Policy',
            self::Rules => 'Contest Rules',
        };
    }
}
