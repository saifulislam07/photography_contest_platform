<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->profileOrCreate();

        seo()->title(__('Profile'))->noindex();

        return Inertia::render('User/Profile', [
            'profile' => [
                'displayName' => $profile->display_name,
                'country' => $user->country,
                'city' => $profile->city,
                'bio' => $profile->bio,
                'website' => $profile->website,
                'instagram' => $profile->instagram,
                'dateOfBirth' => $profile->date_of_birth?->toDateString(),
                'phone' => $profile->phone,
                'showInGallery' => $profile->show_in_gallery ?? true,
                'avatarUrl' => $profile->avatarUrl(),
            ],
            'completeness' => $profile->completeness($user),
            'checklist' => collect($profile->completenessChecklist($user))
                ->map(fn (bool $done, string $key) => ['key' => $key, 'label' => __(Profile::COMPLETENESS_FIELDS[$key]), 'done' => $done])
                ->values(),
            'countries' => config('countries'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'display_name' => ['nullable', 'string', 'max:120'],
            'country' => ['required', Rule::in(array_keys(config('countries')))],
            'city' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'url:https,http', 'max:255'],
            'instagram' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{6,30}$/'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:min_width=200,min_height=200'],
            'remove_avatar' => ['boolean'],
            // Winners gallery and press credit (Phase 21).
            'show_in_gallery' => ['boolean'],
        ]);

        $profile = $user->profileOrCreate();
        $profile->fill([
            ...Arr::only($data, ['display_name', 'city', 'bio', 'website', 'date_of_birth', 'phone']),
            'instagram' => $this->instagramHandle($data['instagram'] ?? null),
            'show_in_gallery' => $request->boolean('show_in_gallery', true),
        ])->save();

        if ($profile->wasChanged('show_in_gallery')) {
            activity('profile')->causedBy($user)->performedOn($profile)->event('gallery_display_changed')
                ->withProperties(['show_in_gallery' => $profile->show_in_gallery])
                ->log($profile->show_in_gallery ? 'Allowed public display in the winners gallery' : 'Turned off public display in the winners gallery');
        }

        if ($user->country !== $data['country']) {
            $user->forceFill(['country' => $data['country']])->save();
            activity('profile')->causedBy($user)->performedOn($user)->event('country_changed')->log('Changed country');
        }

        if ($request->hasFile('avatar')) {
            $profile->addMediaFromRequest('avatar')->toMediaCollection(Profile::AVATAR);
        } elseif ($request->boolean('remove_avatar')) {
            $profile->clearMediaCollection(Profile::AVATAR);
        }

        return back()->with('status', __('Profile saved.'));
    }

    /**
     * Accept "@name", "name" or an instagram.com URL; store the bare handle.
     */
    private function instagramHandle(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $handle = Str::of($value)->trim()
            ->replaceMatches('#^(https?://)?(www\.)?instagram\.com/#i', '')
            ->ltrim('@')
            ->before('/')
            ->before('?')
            ->toString();

        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $handle) ? $handle : null;
    }
}
