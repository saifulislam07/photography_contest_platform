<?php

namespace App\Enums;

/**
 * Downloads built on the queue (App\Jobs\GenerateExport).
 */
enum ExportType: string
{
    case FinanceSummary = 'finance_summary';
    case Orders = 'orders';
    case Refunds = 'refunds';
    case Entries = 'entries';

    public function label(): string
    {
        return match ($this) {
            self::FinanceSummary => 'Revenue summary',
            self::Orders => 'Paid orders',
            self::Refunds => 'Refunds',
            self::Entries => 'Entries',
        };
    }

    public function permission(): string
    {
        return $this === self::Entries ? 'entries.export' : 'reports.export';
    }

    /**
     * @return list<self>
     */
    public static function finance(): array
    {
        return [self::FinanceSummary, self::Orders, self::Refunds];
    }
}
