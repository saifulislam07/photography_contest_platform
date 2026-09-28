<?php

namespace App\Http\Controllers\Account;

use App\Enums\PrivacyRequestType;
use App\Http\Controllers\Controller;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Account settings: name/email and password go to Fortify's endpoints; this
 * controller renders the page and saves notification preferences.
 */
class SettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        seo()->title(__('Settings'))->noindex();

        return Inertia::render('User/Settings', [
            'account' => ['name' => $user->name, 'email' => $user->email, 'emailVerified' => $user->hasVerifiedEmail()],
            'notifications' => $user->notificationPreferences(),
            'twoFactor' => [
                'enabled' => $user->hasConfirmedTwoFactor(),
                'required' => $user->requiresTwoFactor(),
            ],
            'status' => $request->session()->get('status'),
            'privacy' => [
                'exports' => PrivacyRequest::query()->where('user_id', $user->id)->where('type', PrivacyRequestType::Export)
                    ->latest('id')->limit(3)->get()
                    ->map(fn (PrivacyRequest $export) => [
                        'id' => $export->id,
                        'status' => $export->status->value,
                        'statusLabel' => __($export->status->label()),
                        'requestedAt' => $export->created_at?->toIso8601ZuluString(),
                        'expiresAt' => $export->expires_at?->toIso8601ZuluString(),
                        'downloadUrl' => $export->isDownloadable() ? route('account.privacy.download', $export) : null,
                    ]),
                'deletionScheduledFor' => PrivacyRequest::query()->where('user_id', $user->id)->openDeletion()->value('scheduled_for'),
                'graceDays' => PrivacyRequest::GRACE_DAYS,
            ],
        ]);
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rules = array_map(fn () => ['required', 'boolean'], User::NOTIFICATION_DEFAULTS);
        $data = $request->validate($rules);

        $preferences = array_map('boolval', array_intersect_key($data, User::NOTIFICATION_DEFAULTS));
        $user->forceFill(['notification_preferences' => $preferences])->save();

        activity('account')->causedBy($user)->performedOn($user)->event('notifications_updated')
            ->withProperties($preferences)->log('Updated email preferences');

        return back()->with('status', 'notifications-updated');
    }
}
