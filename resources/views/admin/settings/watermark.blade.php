@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.watermark.update') }}" enctype="multipart/form-data" class="max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Watermark on public images">
            <p class="mb-5 text-sm text-gray-600">
                Added to the 1600 px public version of every upload. Originals and the judges’ previews are never watermarked.
                Changes apply to images processed after saving.
            </p>

            <div class="space-y-5">
                @if ($url = $settings->imageUrl())
                    <div class="flex items-center gap-4">
                        <div class="rounded bg-[repeating-conic-gradient(#e5e7eb_0_25%,#fff_0_50%)] bg-[length:16px_16px] p-3">
                            <img src="{{ $url }}" alt="Current watermark" class="h-12 w-auto">
                        </div>
                        <x-admin::checkbox name="remove_image" label="Remove watermark" />
                    </div>
                @else
                    <p class="text-sm text-amber-700">No watermark image — public images are published without one.</p>
                @endif

                <x-admin::input name="image" label="Watermark image" type="file" accept="image/png" hint="Transparent PNG, up to 2 MB." />

                <div class="grid gap-4 md:grid-cols-3">
                    <x-admin::select name="position" label="Position" :value="$settings->position" :options="$positions" />
                    <x-admin::input name="opacity" label="Opacity (%)" type="number" min="0" max="100" :value="$settings->opacity" required />
                    <x-admin::input name="scale" label="Width (% of image)" type="number" min="5" max="60" :value="$settings->scale" required />
                </div>
            </div>
        </x-admin::card>

        @can('settings.update')
            <x-admin::button>Save</x-admin::button>
        @endcan
    </form>
@endsection
