<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Privacy\CookieConsentManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Saves the cookie banner choice (also used by "Cookie settings" in the footer).
 */
class CookieConsentController extends Controller
{
    public function store(Request $request, CookieConsentManager $consent): RedirectResponse
    {
        $data = $request->validate([
            'analytics' => ['required', 'boolean'],
            'marketing' => ['required', 'boolean'],
        ]);

        $consent->record($request, array_keys(array_filter([
            'analytics' => (bool) $data['analytics'],
            'marketing' => (bool) $data['marketing'],
        ])), $request->user());

        return back();
    }
}
