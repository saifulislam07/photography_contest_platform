<?php

namespace App\Enums;

enum InvoiceType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    public function prefix(): string
    {
        return $this === self::Invoice ? 'INV' : 'CN';
    }

    public function label(): string
    {
        return $this === self::Invoice ? 'Invoice' : 'Credit note';
    }
}
