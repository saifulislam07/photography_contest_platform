<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UploadStatus;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Numbers and lists for the admin dashboard. Phase 13 adds entries, revenue and
 * the conversion charts (DASHBOARD SLOT).
 */
class DashboardStats
{
    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        $edition = current_edition();

        return [
            'photographers' => User::role(Role::Photographer->value)->count(),
            'newPhotographers' => User::role(Role::Photographer->value)->where('created_at', '>=', now()->subDays(7))->count(),
            'subscribers' => NewsletterSubscriber::query()->whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->count(),
            'notifyRequests' => NotifyRequest::query()->whereNotNull('confirmed_at')->count(),
            'openMessages' => ContactMessage::query()->whereNull('handled_at')->count(),
            'readyUploads' => $edition ? Upload::query()->where('edition_id', $edition->id)->where('status', UploadStatus::Ready)->count() : 0,
            'publishedPosts' => Post::query()->published()->count(),
        ];
    }

    /**
     * Sign-ups per day for the last $days days (oldest first), for the sparkline.
     *
     * @return array<string, int>
     */
    public function signupsPerDay(int $days = 14): array
    {
        $rows = User::role(Role::Photographer->value)
            ->where('users.created_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->selectRaw('DATE(users.created_at) as day, count(*) as aggregate')
            ->groupBy('day')
            ->pluck('aggregate', 'day');

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $series[$day] = (int) ($rows[$day] ?? 0);
        }

        return $series;
    }

    /**
     * @return Collection<int, User>
     */
    public function latestPhotographers(int $limit = 6): Collection
    {
        return User::role(Role::Photographer->value)->latest()->limit($limit)->get(['id', 'name', 'email', 'country', 'created_at']);
    }

    /**
     * @return Collection<int, ContactMessage>
     */
    public function openMessages(int $limit = 5): Collection
    {
        return ContactMessage::query()->whereNull('handled_at')->latest()->limit($limit)->get(['id', 'name', 'subject', 'created_at']);
    }

    /**
     * @return Collection<int, Activity>
     */
    public function recentActivity(int $limit = 8): Collection
    {
        return Activity::query()->with('causer')->latest()->limit($limit)->get();
    }
}
