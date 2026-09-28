@extends('admin::layouts.app')

@section('title', "Jury — {$edition->name}")

@section('header-actions')
    @can('judging.manage')
        <x-admin::button :href="route('admin.editions.jury.create', $edition)">Add jury member</x-admin::button>
    @endcan
@endsection

@section('content')
    <p class="mb-4 text-sm text-gray-600">
        <a href="{{ route('admin.editions.show', $edition) }}" class="hover:underline">&larr; {{ $edition->name }}</a>
        · Public profiles shown on the Jury page. Judge logins: <a href="{{ route('admin.editions.judges.index', $edition) }}" class="underline">Judges</a>.
    </p>

    <x-admin::card>
        @if ($members->isEmpty())
            <p class="text-sm text-gray-600">No jury members yet.</p>
        @else
            @can('judging.manage')
                <p class="mb-3 text-xs text-gray-500">Drag the handle to change the order on the website.</p>
            @endcan
            <ul class="divide-y divide-gray-100" @can('judging.manage') data-sortable-url="{{ route('admin.editions.jury.reorder', $edition) }}" @endcan>
                @foreach ($members as $member)
                    <li class="flex items-center gap-3 bg-white py-3" data-id="{{ $member->id }}">
                        @can('judging.manage')
                            <button type="button" data-drag-handle class="cursor-grab px-1 text-gray-400 hover:text-gray-700" aria-label="Drag to reorder {{ $member->name }}">&#8942;&#8942;</button>
                        @endcan
                        @if ($photo = $member->getFirstMedia(\App\Models\JuryMember::PHOTO))
                            <img src="{{ $photo->getUrl() }}" alt="" class="h-10 w-10 rounded-full object-cover">
                        @else
                            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-200 text-sm text-gray-500">{{ mb_substr($member->name, 0, 1) }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">
                                {{ $member->name }}
                                @unless ($member->is_published)
                                    <span class="ml-1 rounded bg-gray-200 px-1.5 py-0.5 text-[10px] uppercase text-gray-600">Hidden</span>
                                @endunless
                            </p>
                            <p class="text-xs text-gray-500">{{ $member->title }} @if ($member->country) · {{ config('countries')[$member->country] ?? $member->country }} @endif</p>
                        </div>
                        @can('judging.manage')
                            <a href="{{ route('admin.editions.jury.edit', [$edition, $member]) }}" class="text-sm text-accent hover:underline">Edit</a>
                        @endcan
                    </li>
                @endforeach
            </ul>
            <p data-sortable-status class="mt-2 text-xs text-gray-500" aria-live="polite"></p>
        @endif
    </x-admin::card>
@endsection
