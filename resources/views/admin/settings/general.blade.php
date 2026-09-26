@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.general.update') }}" class="max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Site">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::input name="site_name" label="Site name" :value="$settings->site_name" required maxlength="120" />
                <x-admin::input name="tagline" label="Tagline" :value="$settings->tagline" maxlength="200" />
                <x-admin::input name="support_email" label="Support email" type="email" :value="$settings->support_email" required />
                <x-admin::input name="press_email" label="Press email" type="email" :value="$settings->press_email" />
            </div>
        </x-admin::card>

        <x-admin::card title="Social links">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach ($networks as $network => $networkLabel)
                    <x-admin::input :name="'social_links['.$network.']'" :label="$networkLabel" type="url" placeholder="https://" :value="$settings->social_links[$network] ?? null" />
                @endforeach
            </div>
        </x-admin::card>

        @can('settings.update')
            <x-admin::button>Save</x-admin::button>
        @endcan
    </form>
@endsection
