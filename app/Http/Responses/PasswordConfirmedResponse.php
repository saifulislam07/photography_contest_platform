<?php

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse as PasswordConfirmedResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * After "Confirm your password", continue to the page that asked for it. That page
 * may be in the Blade admin, so the Inertia form gets a full page load.
 */
class PasswordConfirmedResponse implements PasswordConfirmedResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return new JsonResponse('', 201);
        }

        /** @var User|null $user */
        $user = $request->user();
        $url = (string) $request->session()->pull('url.intended', LoginResponse::homeFor($user));

        return $request->header('X-Inertia') ? Inertia::location($url) : redirect()->to($url);
    }
}
