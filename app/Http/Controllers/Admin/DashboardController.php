<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardStats;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(DashboardStats $stats): View
    {
        $edition = current_edition();
        $user = auth()->user();

        return view('admin::dashboard.index', [
            'edition' => $edition,
            'entries' => $edition && $user?->can('entries.view') ? [
                'byStatus' => $stats->entriesByStatus($edition->id),
                'perCategory' => $stats->entriesPerCategory($edition->id),
                'duplicates' => $stats->pendingDuplicates(),
            ] : null,
            'sales' => $edition && $user?->can('orders.view') ? [
                ...$stats->orders($edition->id),
                'latest' => $stats->latestOrders($edition->id),
            ] : null,
            'counts' => $stats->counts(),
            'signups' => $stats->signupsPerDay(),
            'latestPhotographers' => $stats->latestPhotographers(),
            'openMessages' => $stats->openMessages(),
            'activity' => $stats->recentActivity(),
        ]);
    }
}
