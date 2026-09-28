<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailSuppression;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin → Emails → Suppressions: addresses that get no email at all. Bounces and
 * complaints arrive by webhook; admins can block or release an address.
 */
class EmailSuppressionController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->string('q')->trim()->limit(100)->toString();

        return view('admin::emails.suppressions', [
            'suppressions' => EmailSuppression::query()
                ->when($q !== '', fn ($query) => $query->where('email', 'like', "%{$q}%"))
                ->latest('id')
                ->paginate(50)
                ->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'details' => ['nullable', 'string', 'max:250'],
        ]);

        EmailSuppression::suppress($data['email'], 'manual', null, $data['details'] ?? null);

        return back()->with('status', "{$data['email']} will not receive any email.");
    }

    public function destroy(EmailSuppression $suppression): RedirectResponse
    {
        $suppression->delete();

        return back()->with('status', "{$suppression->email} can receive email again.");
    }
}
