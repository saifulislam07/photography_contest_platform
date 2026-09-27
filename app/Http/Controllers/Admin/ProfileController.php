<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The signed-in staff member's own account: name, email, password and 2FA recovery
 * codes. The forms post to Fortify's endpoints; this controller only renders.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('admin::profile.edit', ['user' => $user]);
    }

    /**
     * Behind password.confirm: the codes are as sensitive as the password.
     */
    public function recoveryCodes(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('admin::profile.recovery-codes', ['codes' => $user->recoveryCodes()]);
    }
}
