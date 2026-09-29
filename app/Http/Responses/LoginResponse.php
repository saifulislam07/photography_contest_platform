<?php

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * After login (with or without the 2FA challenge) each user lands in their own
 * area: staff in the admin, judges in judging, photographers in their account —
 * unless they were on their way to a specific page.
 */
class LoginResponse implements LoginResponseContract, TwoFactorLoginResponseContract
{
    public static function homeFor(?User $user): string
    {
        return match (true) {
            $user?->isStaff() === true => route('admin.dashboard'),
            $user?->isJudge() === true => route('judge.dashboard'),
            $user?->isSponsorViewer() === true => route('sponsor.dashboard'),
            default => route('account.dashboard'),
        };
    }

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return new JsonResponse(['two_factor' => false], 200);
        }

        /** @var User|null $user */
        $user = $request->user();
        $url = (string) $request->session()->pull('url.intended', self::homeFor($user));

        // The admin is Blade, not Inertia: make the Inertia login form do a full page load.
        return $request->header('X-Inertia') ? Inertia::location($url) : redirect()->to($url);
    }
}
