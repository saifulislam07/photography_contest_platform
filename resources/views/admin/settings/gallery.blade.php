@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.gallery.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Winners gallery" description="What the public gallery at /winners shows once results are published. Only published editions ever appear.">
            <div class="space-y-4">
                <x-admin::checkbox name="winners_unwatermarked" label="Show award-winning images without the watermark, at full gallery size (up to 2048 px)"
                    :checked="$settings->winners_unwatermarked" hint="Finalists always keep the watermark." />
                <x-admin::checkbox name="show_finalists" label="Show finalists without an award as well"
                    :checked="$settings->show_finalists" hint="Off: only award winners and honorable mentions appear." />
            </div>
            <p class="mt-4 text-xs text-gray-500">Changing these rebuilds the gallery images of every published edition in the background (media queue). Photographers who turned off public display in their profile appear without their name.</p>
        </x-admin::card>

        <x-admin::card title="Press downloads" description="Journalists ask for access on the press page; staff approve them under Press.">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::input name="press_access_days" label="Access lasts (days)" type="number" min="1" max="365" :value="$settings->press_access_days" required
                    hint="How long the emailed personal link works after approval." />
                <x-admin::input name="press_link_minutes" label="Each download link works for (minutes)" type="number" min="5" max="1440" :value="$settings->press_link_minutes" required />
            </div>
        </x-admin::card>

        @can('settings.update')
            <x-admin::button>Save</x-admin::button>
        @endcan
    </form>
@endsection
