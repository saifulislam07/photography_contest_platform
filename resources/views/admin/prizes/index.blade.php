@extends('admin::layouts.app')

@section('title', "Prizes — {$edition->name}")

@section('header-actions')
    <x-admin::button variant="secondary" :href="route('admin.editions.categories.index', $edition)">Categories</x-admin::button>
    @can('categories.create')
        <x-admin::button :href="route('admin.editions.prizes.create', $edition)">New prize</x-admin::button>
    @endcan
@endsection

@section('content')
    <p class="mb-4 text-sm text-gray-600">
        <a href="{{ route('admin.editions.show', $edition) }}" class="hover:underline">&larr; {{ $edition->name }}</a>
    </p>

    <div class="space-y-6">
        @include('admin::prizes.partials.group', ['title' => 'Overall prizes', 'prizes' => $overall, 'categoryId' => null])

        @foreach ($groups as $group)
            @include('admin::prizes.partials.group', [
                'title' => $group['category']->name,
                'prizes' => $group['prizes'],
                'categoryId' => $group['category']->id,
            ])
        @endforeach
    </div>
@endsection
