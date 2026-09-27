<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\TermsVersion;
use App\Models\User;
use App\Services\TermsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The gate page `terms.accepted` sends users to when a newer version needs accepting.
 */
class TermsAcceptanceController extends Controller
{
    public function __construct(private readonly TermsService $terms)
    {
        //
    }

    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pending = $this->terms->pendingFor($user);

        if ($pending->isEmpty()) {
            return redirect()->intended(route('account.dashboard'));
        }

        seo()->title(__('Updated terms'))->noindex();

        return Inertia::render('User/AcceptTerms', [
            'versions' => $pending->map(fn (TermsVersion $version) => [
                'id' => $version->id,
                'type' => $version->type->value,
                'title' => __($version->type->label()),
                'version' => $version->version,
                'summary' => $version->summary,
                'publishedAt' => $version->published_at?->toIso8601ZuluString(),
                'url' => route('legal.show', $version->type->value),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate(['accept' => ['accepted']], ['accept.accepted' => __('Please accept the updated terms to continue.')]);

        $this->terms->accept($user, $this->terms->pendingFor($user), $request);

        return redirect()->intended(route('account.dashboard'));
    }
}
