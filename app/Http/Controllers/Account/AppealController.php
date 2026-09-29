<?php

namespace App\Http\Controllers\Account;

use App\Actions\Appeals\SubmitAppeal;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * An entrant appeals the disqualification of their entry (from My Entries).
 */
class AppealController extends Controller
{
    public function store(Request $request, Entry $entry, SubmitAppeal $appeal): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:20', 'max:3000']]);

        /** @var User $user */
        $user = $request->user();
        $appeal->handle($user, $entry, $data['reason']);

        return back()->with('status', 'appeal-submitted');
    }
}
