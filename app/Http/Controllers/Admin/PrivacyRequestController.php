<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Http\Controllers\Controller;
use App\Models\GuardianConsent;
use App\Models\PrivacyRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Privacy: data exports and account deletions users asked for, and
 * guardian consents for entrants under 18.
 */
class PrivacyRequestController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::enum(PrivacyRequestType::class)],
            'status' => ['nullable', Rule::enum(PrivacyRequestStatus::class)],
        ]);

        return view('admin::privacy.index', [
            'requests' => PrivacyRequest::query()
                ->with('user:id,name,email,anonymized_at')
                ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
                ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->latest('id')->paginate(50)->withQueryString(),
            'counts' => [
                'scheduled' => PrivacyRequest::query()->openDeletion()->count(),
                'exports' => PrivacyRequest::query()->where('type', PrivacyRequestType::Export)->where('created_at', '>=', now()->subDays(30))->count(),
                'deleted' => PrivacyRequest::query()->where('type', PrivacyRequestType::Deletion)->where('status', PrivacyRequestStatus::Completed)->count(),
                'guardians' => GuardianConsent::query()->whereNull('confirmed_at')->count(),
            ],
            'guardianConsents' => GuardianConsent::query()->with(['user:id,name,email', 'edition:id,name'])->latest('id')->limit(20)->get(),
            'types' => PrivacyRequestType::cases(),
            'statuses' => PrivacyRequestStatus::cases(),
        ]);
    }

    /**
     * Stop a scheduled deletion (e.g. the user asked support by email).
     */
    public function cancel(Request $request, PrivacyRequest $privacyRequest): RedirectResponse
    {
        abort_unless($privacyRequest->type === PrivacyRequestType::Deletion && $privacyRequest->status === PrivacyRequestStatus::Scheduled, 409);

        $privacyRequest->forceFill(['status' => PrivacyRequestStatus::Cancelled, 'completed_at' => now()])->save();

        activity('privacy')->causedBy($request->user())->performedOn($privacyRequest)->event('deletion_cancelled_by_staff')
            ->log('Account deletion cancelled by staff');

        return back()->with('status', 'The deletion was cancelled.');
    }
}
