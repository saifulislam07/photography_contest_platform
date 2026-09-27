@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <div class="grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ route('admin.settings.mail.update') }}" class="space-y-6 xl:col-span-2" autocomplete="off">
            @csrf
            @method('PUT')

            <x-admin::card title="SMTP server" description="Outgoing mail: account emails, receipts, newsletters.">
                <x-slot:actions>
                    @if ($settings->use_custom)
                        <x-admin::badge tone="green"><span class="size-1.5 rounded-full bg-current"></span> Using these settings</x-admin::badge>
                    @else
                        <x-admin::badge>Using .env ({{ $envMailer }})</x-admin::badge>
                    @endif
                </x-slot:actions>

                <div class="space-y-5">
                    <x-admin::checkbox name="use_custom" label="Send mail through this SMTP server" :checked="$settings->use_custom"
                        hint="When off, the MAIL_* values from the .env file are used." />

                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="md:col-span-2">
                            <x-admin::input name="host" label="Host" :value="$settings->host" placeholder="smtp.example.com" maxlength="255" />
                        </div>
                        <x-admin::input name="port" label="Port" type="number" :value="$settings->port" min="1" max="65535" required />
                    </div>

                    <x-admin::select name="scheme" label="Encryption" :options="$schemes" :value="$settings->scheme ?? ''" />

                    <div class="grid gap-4 md:grid-cols-2">
                        <x-admin::input name="username" label="Username" :value="$settings->username" maxlength="255" autocomplete="off" />
                        <div>
                            <x-admin::input name="password" label="Password" type="password" maxlength="255" autocomplete="new-password"
                                :placeholder="$settings->password ? '•••••••• (saved)' : ''"
                                hint="Stored encrypted. Leave blank to keep the saved password." />
                            @if ($settings->password)
                                <div class="mt-2"><x-admin::checkbox name="forget_password" label="Remove the saved password" /></div>
                            @endif
                        </div>
                    </div>
                </div>
            </x-admin::card>

            <x-admin::card title="Sender" description="Leave empty to use MAIL_FROM_* from .env.">
                <div class="grid gap-4 md:grid-cols-2">
                    <x-admin::input name="from_address" label="From address" type="email" :value="$settings->from_address" :placeholder="config('mail.from.address')" />
                    <x-admin::input name="from_name" label="From name" :value="$settings->from_name" :placeholder="config('mail.from.name')" maxlength="120" />
                </div>
            </x-admin::card>

            @can('settings.update')
                <x-admin::button>Save</x-admin::button>
            @endcan
        </form>

        <div class="space-y-6">
            @can('settings.update')
                <x-admin::card title="Send a test email" description="Sent immediately with the saved settings, so errors show here.">
                    <form method="POST" action="{{ route('admin.settings.mail.test') }}" class="space-y-4">
                        @csrf
                        <x-admin::input name="to" label="Recipient" type="email" :value="auth()->user()->email" required />
                        <x-admin::button variant="secondary" icon="mail">Send test email</x-admin::button>
                    </form>
                </x-admin::card>
            @endcan

            <x-admin::card title="Tips">
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>Port 587 with STARTTLS is the usual choice; 465 needs SSL/TLS.</li>
                    <li>Set SPF, DKIM and DMARC records for the sender domain, or mail lands in spam.</li>
                    <li>After changing settings run <code class="rounded bg-gray-100 px-1">php artisan queue:restart</code> so queued mail uses them.</li>
                </ul>
            </x-admin::card>
        </div>
    </div>
@endsection
