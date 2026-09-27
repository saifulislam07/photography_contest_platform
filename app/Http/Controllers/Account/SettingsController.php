<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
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
