@extends('admin::layouts.app')

@section('title', 'FAQ')

@section('header-actions')
    @can('cms.create')
        <x-admin::button :href="route('admin.faqs.create')">New question</x-admin::button>
    @endcan
@endsection

@section('content')
    <x-admin::card>
        @if ($faqs->isEmpty())
            <p class="text-sm text-gray-600">No questions yet.</p>
        @else
            @can('cms.update')
                <p class="mb-3 text-xs text-gray-500">Drag the handle to change the order.</p>
            @endcan
            <ul class="divide-y divide-gray-100" @can('cms.update') data-sortable-url="{{ route('admin.faqs.reorder') }}" @endcan>
                @foreach ($faqs as $faq)
                    <li class="flex items-center gap-3 bg-white py-3" data-id="{{ $faq->id }}">
                        @can('cms.update')
                            <button type="button" data-drag-handle class="cursor-grab px-1 text-gray-400 hover:text-gray-700" aria-label="Drag to reorder">&#8942;&#8942;</button>
                        @endcan
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $faq->question }}</p>
                            <p class="text-xs text-gray-500">
                                {{ $faq->group ?: 'No group' }}
                                @unless ($faq->is_published) · <span class="text-amber-700">Hidden</span> @endunless
                            </p>
                        </div>
                        @can('cms.update')
                            <a href="{{ route('admin.faqs.edit', $faq) }}" class="text-sm text-accent hover:underline">Edit</a>
                        @endcan
                    </li>
                @endforeach
            </ul>
            <p data-sortable-status class="mt-2 text-xs text-gray-500" aria-live="polite"></p>
        @endif
    </x-admin::card>
@endsection
