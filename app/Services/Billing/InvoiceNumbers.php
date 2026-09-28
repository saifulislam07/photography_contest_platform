<?php

namespace App\Services\Billing;

use App\Enums\InvoiceType;
use App\Services\Sequences;
use Carbon\CarbonInterface;

/**
 * Gap-free document numbers per type and calendar year: INV-2026-000001,
 * CN-2026-000001. Must be called inside the transaction that creates the
 * document (see App\Services\Sequences).
 */
class InvoiceNumbers
{
    public function __construct(private readonly Sequences $sequences)
    {
        //
    }

    public function next(InvoiceType $type, CarbonInterface $issuedAt): string
    {
        $prefix = $type->prefix().'-'.$issuedAt->format('Y');

        return sprintf('%s-%06d', $prefix, $this->sequences->next('invoice_sequences', $prefix));
    }
}
