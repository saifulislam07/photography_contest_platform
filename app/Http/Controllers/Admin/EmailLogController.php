<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EmailStatus;
use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Emails → Delivery log: what was sent, stopped, bounced.
 */
class EmailLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(EmailStatus::class)],
            'template' => ['nullable', 'string', 'max:80'],
        ]);

        $logs = EmailLog::query()
            ->with('user:id,name')
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($inner) => $inner
                ->where('email', 'like', "%{$q}%")->orWhere('subject', 'like', "%{$q}%")))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['template'] ?? null, fn ($query, $key) => $query->where('template_key', $key))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $since = now()->subDays(30);

        return view('admin::emails.log', [
            'logs' => $logs,
            'statuses' => collect(EmailStatus::cases())->mapWithKeys(fn (EmailStatus $s) => [$s->value => $s->label()])->all(),
            'templates' => EmailLog::query()->whereNotNull('template_key')->distinct()->orderBy('template_key')->pluck('template_key'),
            'counts' => EmailLog::query()->where('created_at', '>=', $since)
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }
}
