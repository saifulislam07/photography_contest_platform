@extends('admin::layouts.app')

@section('title', $asset->exists ? $asset->title : 'Add press file')

@section('content')
    <a href="{{ route('admin.press.assets.index') }}" class="text-sm text-gray-500 hover:text-ink">← Press kit</a>

    <div class="mt-4 grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ $asset->exists ? route('admin.press.assets.update', $asset) : route('admin.press.assets.store') }}"
              enctype="multipart/form-data" class="space-y-6 xl:col-span-2">
            @csrf
            @if ($asset->exists) @method('PUT') @endif

            <x-admin::card title="File" description="JPEG, PNG, WebP, PDF or ZIP, up to 15 MB. The file is never public: approved press download it through a link that expires.">
                @if ($asset->exists)
                    <p class="mb-3 text-sm text-gray-600">Current: <span class="font-medium">{{ $asset->original_name }}</span> · {{ $asset->humanSize() }}</p>
                @endif
                <input type="file" name="file" accept=".jpg,.jpeg,.png,.webp,.pdf,.zip" @unless($asset->exists) required @endunless class="block w-full text-sm">
                @error('file')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </x-admin::card>

            <x-admin::card title="Details">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-admin::input name="title" label="Title" :value="old('title', $asset->title)" required maxlength="200" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-admin::textarea name="description" label="Description" rows="3" :value="old('description', $asset->description)" class="font-sans" />
                    </div>
                    <x-admin::input name="credit_line" label="Credit line" :value="old('credit_line', $asset->credit_line)" maxlength="300" placeholder="© Photographer / Contest" />
                    <x-admin::select name="edition_id" label="Edition" :options="$editions" :value="old('edition_id', $asset->edition_id)" />
                    <div class="sm:col-span-2">
                        <x-admin::input name="license_note" label="Licence note" :value="old('license_note', $asset->license_note)" maxlength="500"
                            hint="E.g. “Editorial use in coverage of the awards only. No cropping.”" />
                    </div>
                    <x-admin::input name="sort_order" label="Order" type="number" min="0" max="9999" :value="old('sort_order', $asset->sort_order ?? 0)" />
                    <div class="flex items-end pb-2">
                        <x-admin::checkbox name="is_published" label="List on the press page" :checked="(bool) old('is_published', $asset->is_published)" />
                    </div>
                </div>
            </x-admin::card>

            @can('press.manage')
                <x-admin::button>{{ $asset->exists ? 'Save' : 'Add file' }}</x-admin::button>
            @endcan
        </form>

        @if ($asset->exists)
            <div class="space-y-6">
                @if ($preview = $asset->previewUrl())
                    <x-admin::card title="Preview"><img src="{{ $preview }}" alt="" class="w-full rounded"></x-admin::card>
                @endif
                @can('press.manage')
                    <form method="POST" action="{{ route('admin.press.assets.destroy', $asset) }}" data-confirm="Delete “{{ $asset->title }}”? Journalists will no longer see it.">
                        @csrf
                        @method('DELETE')
                        <x-admin::button variant="danger" icon="trash">Delete file</x-admin::button>
                    </form>
                @endcan
            </div>
        @endif
    </div>
@endsection
