<?php

namespace App\Http\Controllers\Account;

use App\Enums\EntryStatus;
use App\Http\Controllers\Controller;
use App\Models\Entry;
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
            // Entries in the cart are the unpaid ones until checkout exists (Phase 11).
            'entryCounts' => $this->entryCounts($user),
            'emailVerified' => $user->hasVerifiedEmail(),
            'profileCompleteness' => $profile->completeness($user),
        ]);
    }

    /**
     * @return array{draft: int, unpaid: int, submitted: int}
     */
    private function entryCounts(User $user): array
    {
        $edition = current_edition();

        if ($edition === null) {
            return ['draft' => 0, 'unpaid' => 0, 'submitted' => 0];
        }

        $counts = Entry::query()
            ->where('user_id', $user->id)
            ->where('edition_id', $edition->id)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'draft' => (int) ($counts[EntryStatus::Draft->value] ?? 0),
            'unpaid' => (int) ($counts[EntryStatus::InCart->value] ?? 0),
            'submitted' => (int) ($counts[EntryStatus::Submitted->value] ?? 0),
        ];
    }
}
