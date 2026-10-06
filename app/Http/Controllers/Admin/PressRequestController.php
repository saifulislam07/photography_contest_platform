<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Press\DecidePressRequest;
use App\Enums\PressRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\PressRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Journalists asking for the press downloads (Phase 21): approve, decline or revoke.
 */
class PressRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString() ?: 'pending';

        return view('admin::press.requests.index', [
            'status' => $status,
            'counts' => PressRequest::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status'),
            'requests' => PressRequest::query()
                ->when($status !== 'all', fn ($query) => $query->where('status', $status))
                ->with('decider')
                ->latest()
                ->paginate(30)
                ->withQueryString(),
        ]);
    }

    public function decide(Request $request, PressRequest $pressRequest, DecidePressRequest $decide): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'revoked'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $staff */
        $staff = $request->user();
        $decision = PressRequestStatus::from($data['decision']);

        try {
            $decide->handle($pressRequest, $decision, $staff, $data['note'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', match ($decision) {
            PressRequestStatus::Approved => "{$pressRequest->name} has access until {$pressRequest->access_expires_at?->toFormattedDayDateString()}; the link was emailed.",
            PressRequestStatus::Rejected => "Declined; {$pressRequest->name} was told by email.",
            default => "Access for {$pressRequest->name} was revoked.",
        });
    }
}
