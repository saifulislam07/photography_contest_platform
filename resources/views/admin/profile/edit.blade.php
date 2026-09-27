@extends('admin::layouts.app')

@section('title', 'My profile')

@section('content')
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <form method="POST" action="{{ route('user-profile-information.update') }}">
                @csrf
                @method('PUT')
                <x-admin::card title="Profile" description="Your name and sign-in email. Changing the email asks you to verify the new address.">
                    <div class="grid gap-4 md:grid-cols-2">
                        <x-admin::input name="name" label="Name" :value="$user->name" bag="updateProfileInformation" required maxlength="255" autocomplete="name" />
                        <x-admin::input name="email" label="Email" type="email" :value="$user->email" bag="updateProfileInformation" required autocomplete="email" />
                    </div>
                    <div class="mt-5"><x-admin::button>Save profile</x-admin::button></div>
                </x-admin::card>
            </form>

            <form method="POST" action="{{ route('user-password.update') }}">
                @csrf
                @method('PUT')
                <x-admin::card title="Password">
                    <div class="grid gap-4 md:grid-cols-3">
                        <x-admin::input name="current_password" label="Current password" type="password" bag="updatePassword" required autocomplete="current-password" />
                        <x-admin::input name="password" label="New password" type="password" bag="updatePassword" required autocomplete="new-password" />
                        <x-admin::input name="password_confirmation" label="Repeat new password" type="password" bag="updatePassword" required autocomplete="new-password" />
                    </div>
                    <div class="mt-5"><x-admin::button>Change password</x-admin::button></div>
                </x-admin::card>
            </form>
        </div>

        <div class="space-y-6">
            <x-admin::card title="Two-factor authentication">
                <x-slot:actions>
                    @if ($user->hasConfirmedTwoFactor())
                        <x-admin::badge tone="green"><span class="size-1.5 rounded-full bg-current"></span> On</x-admin::badge>
                    @else
                        <x-admin::badge tone="amber">Not set up</x-admin::badge>
                    @endif
                </x-slot:actions>

                @if ($user->hasConfirmedTwoFactor())
                    <p class="text-sm text-gray-600">
                        Required for staff accounts, so it cannot be switched off. If you lose your phone, log in with a recovery code.
                    </p>
                    <x-admin::button variant="secondary" icon="eye" class="mt-4" :href="route('admin.profile.recovery-codes')">Show recovery codes</x-admin::button>
                @else
                    <p class="text-sm text-gray-600">Staff accounts must use an authenticator app.</p>
                    <x-admin::button class="mt-4" :href="route('two-factor.setup')">Set up now</x-admin::button>
                @endif
            </x-admin::card>

            <x-admin::card title="Account">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Role</dt><dd class="font-medium">{{ $user->getRoleNames()->map(fn ($role) => \Illuminate\Support\Str::headline($role))->implode(', ') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Member since</dt><dd>{{ $user->created_at?->format('j M Y') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Email verified</dt><dd>{{ $user->email_verified_at ? 'Yes' : 'No' }}</dd></div>
                </dl>
            </x-admin::card>
        </div>
    </div>
@endsection
