<?php

namespace App\Services;

use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\UploadStatus;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Entry;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\Order;
use App\Models\Post;
use App\Models\Upload;
use App\Models\UploadDuplicate;
use App\Models\User;
use App\Services\Reports\FinanceReport;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Numbers and lists for the admin dashboard: audience and content, plus the
 * submission period (entries, orders, revenue, duplicate flags) of the active edition.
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

    /**
     * Entries of the active edition per status (every status present, in enum order).
     *
     * @return array<string, int>
     */
    public function entriesByStatus(int $editionId): array
    {
        $counts = Entry::query()->where('edition_id', $editionId)
            ->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return collect(EntryStatus::cases())->mapWithKeys(fn (EntryStatus $s) => [$s->value => (int) ($counts[$s->value] ?? 0)])->all();
    }

    /**
     * Submitted entries per category of the active edition.
     *
     * @return list<array{name: string, count: int}>
     */
    public function entriesPerCategory(int $editionId): array
    {
        $counts = Entry::query()->where('edition_id', $editionId)->where('status', EntryStatus::Submitted)
            ->selectRaw('category_id, count(*) as aggregate')->groupBy('category_id')->pluck('aggregate', 'category_id');

        return Category::query()->where('edition_id', $editionId)->ordered()->get()
            ->map(fn (Category $category) => ['name' => (string) $category->name, 'count' => (int) ($counts[$category->id] ?? 0)])
            ->values()->all();
    }

    /**
     * @return array{today: int, total: int, revenue: list<array{currency: string, gross: int}>}
     */
    public function orders(int $editionId): array
    {
        $paid = fn () => Order::query()->where('edition_id', $editionId)->whereIn('status', FinanceReport::PAID_STATUSES);

        return [
            'today' => $paid()->where('paid_at', '>=', now()->startOfDay())->count(),
            'total' => $paid()->count(),
            'revenue' => $paid()->where('status', '!=', OrderStatus::Refunded)
                ->selectRaw('currency, sum(total) as gross')->groupBy('currency')->orderBy('currency')->get()
                ->map(fn (Order $row) => ['currency' => $row->currency, 'gross' => (int) $row->getAttribute('gross')])->values()->all(),
        ];
    }

    /**
     * @return Collection<int, Order>
     */
    public function latestOrders(int $editionId, int $limit = 6): Collection
    {
        return Order::query()->where('edition_id', $editionId)->whereIn('status', FinanceReport::PAID_STATUSES)
            ->with('user:id,name,email')->withCount('items')->latest('paid_at')->limit($limit)->get();
    }

    public function pendingDuplicates(): int
    {
        return UploadDuplicate::query()->whereNull('reviewed_at')->count();
    }
}
