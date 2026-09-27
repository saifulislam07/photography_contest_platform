<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\LoginWithGoogle;
use App\Exceptions\SocialLoginException;
use App\Http\Controllers\Controller;
use App\Http\Responses\LoginResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class GoogleController extends Controller
{
    public function redirect(): SymfonyRedirect
    {
        return Socialite::driver(LoginWithGoogle::PROVIDER)->redirect();
    }

    public function callback(Request $request, LoginWithGoogle $loginWithGoogle): RedirectResponse
    {
        try {
            $user = $loginWithGoogle->handle(Socialite::driver(LoginWithGoogle::PROVIDER)->user());
        } catch (SocialLoginException $e) {
            return redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('login')->withErrors(['email' => 'Google sign-in failed. Please try again.']);
        }

        // Google must not bypass two-factor: hand over to Fortify's challenge like a password login.
        if ($user->hasConfirmedTwoFactor()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => true]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(LoginResponse::homeFor($user));
    }
}
