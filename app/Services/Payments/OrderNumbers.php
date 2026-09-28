<?php

namespace App\Services\Payments;

use App\Models\Edition;
use App\Services\Sequences;

/**
 * Human-readable, gap-free order numbers per edition year: PC27-000123.
 * Call inside the checkout transaction (see App\Services\Sequences).
 */
class OrderNumbers
{
    public function __construct(private readonly Sequences $sequences)
    {
        //
    }

    public function next(Edition $edition): string
    {
        $prefix = config('payments.order_number_prefix', 'PC').substr((string) $edition->year, -2);

        return sprintf('%s-%06d', $prefix, $this->sequences->next('order_sequences', $prefix));
    }
}
