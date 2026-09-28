<?php

namespace App\Http\Controllers;

use App\Actions\Privacy\RequestGuardianConsent;
use App\Models\Edition;
use App\Models\GuardianConsent;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Guardian consent for entrants under 18: the entrant asks (from the cart),
 * the guardian confirms from the emailed link (no account needed).
 */
class GuardianConsentController extends Controller
{
    public function request(Request $request, RequestGuardianConsent $consent): RedirectResponse
    {
        $data = $request->validate([
            'guardian_name' => ['required', 'string', 'max:150'],
            'guardian_email' => ['required', 'email', 'max:255'],
        ]);

        $current = current_edition();
        abort_if($current === null, 404);

        /** @var User $user */
        $user = $request->user();
        $consent->handle($user, Edition::query()->findOrFail($current->id), $data['guardian_name'], $data['guardian_email'], $request->ip());

        return back()->with('status', __('We emailed :email. Your entries can be paid for once they confirm.', ['email' => $data['guardian_email']]));
    }

    public function show(string $token): Response
    {
        $consent = $this->find($token);

        seo()->title(__('Parental consent'))->noindex();

        return Inertia::render('Public/GuardianConsent', [
            'guardianName' => $consent->guardian_name,
            'entrantName' => $consent->user->name,
            'editionName' => $consent->edition->name,
            'confirmed' => $consent->isConfirmed(),
            'action' => route('guardian-consent.confirm', $token),
            'rulesUrl' => route('legal.show', 'rules'),
            'privacyUrl' => route('legal.show', 'privacy'),
        ]);
    }

    public function confirm(Request $request, string $token): RedirectResponse
    {
        $request->validate(['agree' => ['accepted']]);
        $consent = $this->find($token);

        if (! $consent->isConfirmed()) {
            $consent->forceFill([
                'confirmed_at' => now(),
                'confirmed_ip' => $request->ip(),
                'confirmed_user_agent' => Str::limit((string) $request->userAgent(), 490),
            ])->save();

            activity('privacy')->performedOn($consent)->event('guardian_confirmed')
                ->withProperties(['user_id' => $consent->user_id, 'edition_id' => $consent->edition_id])
                ->log("Guardian consent confirmed for user #{$consent->user_id}");
        }

        return back();
    }

    private function find(string $token): GuardianConsent
    {
        $consent = GuardianConsent::findByToken($token);
        abort_if($consent === null, 404);

        return $consent->load(['user', 'edition']);
    }
}
