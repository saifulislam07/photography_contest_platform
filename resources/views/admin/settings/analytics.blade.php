@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.analytics.update') }}" class="max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Google Analytics 4" description="Visitor statistics for the public website. The admin and judging areas are never tracked.">
            <x-slot:actions>
                @if ($settings->enabled())
                    <x-admin::badge tone="green"><span class="size-1.5 rounded-full bg-current"></span> Active</x-admin::badge>
                @else
                    <x-admin::badge>Off</x-admin::badge>
                @endif
            </x-slot:actions>

            <div class="space-y-5">
                <x-admin::input name="ga_measurement_id" label="Measurement ID" :value="$settings->ga_measurement_id" placeholder="G-XXXXXXXXXX" maxlength="30"
                    hint="Google Analytics → Admin → Data streams → your web stream. Leave empty to turn analytics off." />

                <x-admin::checkbox name="require_consent" label="Only load after the visitor accepts analytics cookies" :checked="$settings->require_consent"
                    hint="Required for visitors from the EU/UK (GDPR). The cookie banner arrives in Phase 14; until then, with this on, no visitor is tracked." />
            </div>
        </x-admin::card>

        @can('settings.update')
            <x-admin::button>Save</x-admin::button>
        @endcan
    </form>
@endsection
