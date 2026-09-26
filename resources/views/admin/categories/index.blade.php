@extends('admin::layouts.app')

@section('title', "Categories — {$edition->name}")

@section('header-actions')
    <x-admin::button variant="secondary" :href="route('admin.editions.prizes.index', $edition)">Prizes</x-admin::button>
    @can('categories.create')
        <x-admin::button :href="route('admin.editions.categories.create', $edition)">New category</x-admin::button>
    @endcan
@endsection

@section('content')
    <p class="mb-4 text-sm text-gray-600">
        <a href="{{ route('admin.editions.show', $edition) }}" class="hover:underline">&larr; {{ $edition->name }}</a>
    </p>

    <x-admin::card>
        @if ($categories->isEmpty())
            <p class="text-sm text-gray-600">No categories yet.</p>
        @else
            @can('categories.update')
                <p class="mb-3 text-xs text-gray-500">Drag the handle to change the order shown on the website.</p>
            @endcan
            <ul
                class="divide-y divide-gray-100"
                @can('categories.update') data-sortable-url="{{ route('admin.editions.categories.reorder', $edition) }}" @endcan
            >
                @foreach ($categories as $category)
                    <li class="flex flex-wrap items-center gap-3 bg-white py-3" data-id="{{ $category->id }}">
                        @can('categories.update')
                            <button type="button" data-drag-handle class="cursor-grab px-1 text-gray-400 hover:text-gray-700" aria-label="Drag to reorder {{ $category->name }}">&#8942;&#8942;</button>
                        @endcan
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">
                                {{ $category->name }}
                                @unless ($category->is_active)
                                    <span class="ml-1 rounded bg-gray-200 px-1.5 py-0.5 text-[10px] uppercase text-gray-600">Hidden</span>
                                @endunless
                                @if ($category->is_youth)
                                    <span class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-[10px] uppercase text-blue-700">Youth</span>
                                @endif
                            </p>
                            <p class="text-xs text-gray-500">
                                {{ $category->type->label() }}
                                @if ($category->type === \App\Enums\CategoryType::Series)
                                    ({{ $category->series_min_images }}–{{ $category->series_max_images }} images)
                                @endif
                                · {{ implode(', ', $category->uploadRules()->allowedExtensions()) }}
                                · min {{ $category->min_long_edge_px }}px
                                · max {{ $category->max_file_mb }} MB
                                · {{ $category->color_mode->label() }}
                                · up to {{ $category->max_entries_per_user }} per person
                                · {{ $category->prizes_count }} {{ Str::plural('prize', $category->prizes_count) }}
                            </p>
                        </div>
                        @can('categories.update')
                            <a href="{{ route('admin.editions.categories.edit', [$edition, $category]) }}" class="text-sm text-accent hover:underline">Edit</a>
                        @endcan
                    </li>
                @endforeach
            </ul>
            <p data-sortable-status class="mt-2 text-xs text-gray-500" aria-live="polite"></p>
        @endif
    </x-admin::card>
@endsection
