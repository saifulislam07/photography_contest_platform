@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.seo.update') }}" enctype="multipart/form-data" class="max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Search engines and sharing">
            <div class="space-y-4">
                <x-admin::input name="title_suffix" label="Title suffix" :value="$settings->title_suffix" maxlength="120"
                    hint="Added after every page title, e.g. “ — International Photography Awards”. Include the leading separator." />
                <x-admin::textarea name="default_description" label="Default description" rows="3" :value="$settings->default_description" maxlength="300"
                    hint="Used when a page has no description of its own. Aim for 120–160 characters." />

                @if ($url = $settings->defaultOgImageUrl())
                    <div class="flex items-center gap-4">
                        <img src="{{ $url }}" alt="" class="h-20 w-36 rounded object-cover">
                        <x-admin::checkbox name="remove_default_og_image" label="Remove image" />
                    </div>
                @endif
                <x-admin::input name="default_og_image" label="Default share image" type="file" accept="image/jpeg,image/png"
                    hint="Shown when links are shared on social media. 1200 × 630 px, JPEG or PNG." />
            </div>
        </x-admin::card>

        @can('settings.update')
            <x-admin::button>Save</x-admin::button>
        @endcan
    </form>
@endsection
