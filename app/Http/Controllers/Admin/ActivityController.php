<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/**
 * Admin → Activity log: everything spatie/activitylog recorded, filterable by
 * who did it, what it was about, the log/event and the date.
 */
class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'causer' => ['nullable', 'string', 'max:100'],
            'subject' => ['nullable', 'string', 'max:100'],
            'log' => ['nullable', 'string', 'max:50'],
            'event' => ['nullable', 'string', 'max:50'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $activity = Activity::query()
            ->with(['causer', 'subject'])
            ->when($filters['causer'] ?? null, function (Builder $q, string $term) {
                $ids = User::query()->where('email', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")->limit(200)->pluck('id');
                $q->where('causer_type', (new User)->getMorphClass())->whereIn('causer_id', $ids);
            })
            ->when($filters['subject'] ?? null, fn (Builder $q, string $type) => $q->where('subject_type', $type))
            ->when($filters['log'] ?? null, fn (Builder $q, string $log) => $q->where('log_name', $log))
            ->when($filters['event'] ?? null, fn (Builder $q, string $event) => $q->where('event', $event))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('created_at', '>=', CarbonImmutable::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('created_at', '<=', CarbonImmutable::parse($to)->endOfDay()))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin::activity.index', [
            'activity' => $activity,
            'subjectTypes' => Activity::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'logs' => Activity::query()->whereNotNull('log_name')->distinct()->orderBy('log_name')->pluck('log_name'),
            'events' => Activity::query()->whereNotNull('event')->distinct()->orderBy('event')->pluck('event'),
        ]);
    }
}
