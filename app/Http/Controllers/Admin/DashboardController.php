<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardStats;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(DashboardStats $stats): View
    {
        return view('admin::dashboard.index', [
            'edition' => current_edition(),
            'counts' => $stats->counts(),
            'signups' => $stats->signupsPerDay(),
            'latestPhotographers' => $stats->latestPhotographers(),
            'openMessages' => $stats->openMessages(),
            'activity' => $stats->recentActivity(),
        ]);
    }
}
