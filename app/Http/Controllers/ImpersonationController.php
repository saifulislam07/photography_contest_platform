<?php

namespace App\Http\Controllers;

use App\Services\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Back to my account" from the impersonation banner.
 */
class ImpersonationController extends Controller
{
    public function stop(Request $request, Impersonation $impersonation): RedirectResponse
    {
        $target = $request->user();
        $impersonator = $impersonation->stop();

        abort_if($impersonator === null, 403);

        return redirect()->route('admin.users.show', $target);
    }
}
