<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page staff and judges are sent to until two-factor authentication is
 * confirmed. The enable/confirm actions themselves are Fortify's endpoints.
 */
class TwoFactorSetupController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $enabled = $user->two_factor_secret !== null;
        $confirmed = $user->hasConfirmedTwoFactor();

        seo()->title(__('Two-factor authentication'))->noindex();

        return Inertia::render('Auth/TwoFactorSetup', [
            'required' => $user->requiresTwoFactor(),
            'enabled' => $enabled,
            'confirmed' => $confirmed,
            'qrCodeSvg' => $enabled && ! $confirmed ? $user->twoFactorQrCodeSvg() : null,
            'setupKey' => $enabled && ! $confirmed ? decrypt($user->two_factor_secret) : null,
            'recoveryCodes' => $confirmed && $request->session()->get('status') === 'two-factor-authentication-confirmed'
                ? $user->recoveryCodes()
                : null,
            'continueUrl' => $this->continueUrl($request, $user),
        ]);
    }

    /**
     * Where "Continue" leads once 2FA is on. The intended URL is usually used up by the
     * password confirmation on the way here, so fall back to the user's own area.
     */
    private function continueUrl(Request $request, User $user): string
    {
        $fallback = match (true) {
            $user->isStaff() => route('admin.dashboard'),
            $user->isJudge() => route('judge.dashboard'),
            default => route('account.dashboard'),
        };

        return $request->session()->get('url.intended', $fallback);
    }
}
