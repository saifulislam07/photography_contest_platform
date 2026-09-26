<?php

namespace App\Http\Controllers\Judge;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        seo()->title(__('Judging'))->noindex();

        // Phase 16 replaces this with "my rounds".
        return Inertia::render('Judge/Dashboard');
    }
}
