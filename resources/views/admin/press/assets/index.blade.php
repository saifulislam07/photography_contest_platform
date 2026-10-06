@extends('admin::layouts.app')

@section('title', 'Press kit')

@section('content')
    @include('admin::press.partials.tabs')

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">
            Files for journalists: logo pack, fact sheet, jury portraits. Everyone sees the list on the
            <a href="{{ route('press') }}" class="font-medium text-accent hover:underline" target="_blank" rel="noopener">press page</a>;
            only approved press get download links. The award-winning photos are added there automatically.
        </p>
        @can('press.manage')
            <x-admin::button icon="plus" :href="route('admin.press.assets.create')">Add file</x-admin::button>
        @endcan
    </div>

    <x-admin::card :flush="true">
        @if ($assets->isEmpty())
            <x-admin::empty icon="pages" title="No press files yet" text="Add a logo pack or a fact sheet for journalists." />
        @else
            <table class="text-sm">
                <thead><tr><th>File</th><th>Edition</th><th>Credit</th><th class="text-right">Size</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($assets as $asset)
                        <tr>
                            <td>
                                <a href="{{ route('admin.press.assets.edit', $asset) }}" class="flex items-center gap-3 hover:text-accent">
                                    <span class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded border border-gray-100 bg-gray-50 text-[10px] font-semibold text-gray-500">
                                        @if ($preview = $asset->previewUrl())<img src="{{ $preview }}" alt="" class="size-full object-cover">@else{{ $asset->extension() }}@endif
                                    </span>
                                    <span>
                                        <span class="block font-medium">{{ $asset->title }}</span>
                                        <span class="block text-xs text-gray-500">{{ $asset->original_name }}</span>
                                    </span>
                                </a>
                            </td>
                            <td class="text-gray-600">{{ $asset->edition?->name ?? '—' }}</td>
                            <td class="max-w-56 truncate text-gray-600">{{ $asset->credit_line ?: '—' }}</td>
                            <td class="text-right tabular-nums">{{ $asset->humanSize() }}</td>
                            <td><x-admin::badge :tone="$asset->is_published ? 'green' : 'gray'">{{ $asset->is_published ? 'Listed' : 'Hidden' }}</x-admin::badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-admin::card>
@endsection
