<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PublicSite;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, PublicSite $site): Response
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->profileOrCreate();
        $now = CarbonImmutable::now();

        seo()->title(__('Dashboard'))->noindex();

        return Inertia::render('User/Dashboard', [
            'countdown' => $site->countdown(),
            // Upcoming phase changes only.
            'deadlines' => array_values(array_filter(
                $site->timeline(),
                fn (array $row) => CarbonImmutable::parse($row['startsAt'])->isAfter($now) || $row['current'],
            )),
            // ENTRIES SLOT: Phase 9 counts real entries; Phase 11A counts unpaid carts.
            'entryCounts' => ['draft' => 0, 'unpaid' => 0, 'submitted' => 0],
            'emailVerified' => $user->hasVerifiedEmail(),
            'profileCompleteness' => $profile->completeness($user),
        ]);
    }
}
