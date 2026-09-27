@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.branding.update') }}" enctype="multipart/form-data" class="max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Logo and favicon">
            <div class="space-y-5">
                @if ($url = $settings->logoUrl())
                    <div class="flex items-center gap-4">
                        <img src="{{ $url }}" alt="Current logo" class="h-12 w-auto rounded bg-gray-50 p-1">
                        <x-admin::checkbox name="remove_logo" label="Remove logo" />
                    </div>
                @endif
                <x-admin::input name="logo" label="Logo" type="file" accept="image/png,image/webp,image/jpeg" hint="PNG, WebP or JPEG, up to 2 MB. SVG is not accepted for security reasons." />

                @if ($url = $settings->faviconUrl())
                    <div class="flex items-center gap-4">
                        <img src="{{ $url }}" alt="Current favicon" class="h-8 w-8">
                        <x-admin::checkbox name="remove_favicon" label="Remove favicon" />
                    </div>
                @endif
                <x-admin::input name="favicon" label="Favicon" type="file" accept="image/png,.ico" hint="Square PNG (at least 64 × 64 px) or ICO." />
            </div>
        </x-admin::card>

        <x-admin::card title="Home page hero" description="The large photo at the top of the home page. Landscape, at least 1600 px wide; the headline sits on its lower left.">
            <div class="space-y-4">
                @if ($url = $settings->heroImageUrl())
                    <div class="flex flex-wrap items-end gap-4">
                        <img src="{{ $url }}" alt="Current hero photo" class="aspect-16/7 w-full max-w-md rounded-lg object-cover">
                        <x-admin::checkbox name="remove_hero_image" label="Remove hero photo" />
                    </div>
                @endif
                <x-admin::input name="hero_image" label="Hero photo" type="file" accept="image/jpeg,image/webp" hint="JPEG or WebP, up to 8 MB. Without a photo the hero uses the first category cover." />
            </div>
        </x-admin::card>

        <x-admin::card title="Colours">
            <p class="mb-4 text-sm text-gray-600">Check that text on the primary colour stays readable (WCAG AA contrast).</p>
            <div class="grid gap-4 md:grid-cols-3">
                @foreach (['primary_color' => 'Primary (buttons, links)', 'primary_dark_color' => 'Primary hover', 'ink_color' => 'Text'] as $field => $fieldLabel)
                    <div>
                        <label for="{{ $field }}" class="mb-1 block text-sm font-medium text-gray-700">{{ $fieldLabel }}</label>
                        <div class="flex items-center gap-2">
                            <input type="color" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $settings->{$field}) }}" class="h-10 w-14 rounded border border-gray-300">
                            <code class="text-sm text-gray-600">{{ old($field, $settings->{$field}) }}</code>
                        </div>
                        @error($field) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
        </x-admin::card>

        @can('settings.update')
            <x-admin::button>Save</x-admin::button>
        @endcan
    </form>
@endsection
