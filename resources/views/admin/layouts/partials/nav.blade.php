@php
    $item = fn (string $pattern) => request()->routeIs($pattern)
        ? 'block rounded px-3 py-2 bg-white/10 text-white'
        : 'block rounded px-3 py-2 hover:bg-white/10';
@endphp

<a href="{{ route('admin.dashboard') }}" class="{{ $item('admin.dashboard') }}">Dashboard</a>

@can('editions.view')
    <a href="{{ route('admin.editions.index') }}" class="{{ $item('admin.editions.index') }}">Editions</a>
@endcan

@if ($current = current_edition())
    <p class="mt-4 px-3 pb-1 text-[11px] uppercase tracking-wide text-gray-500">{{ $current->name }}</p>
    @can('categories.view')
        <a href="{{ route('admin.editions.categories.index', $current->id) }}" class="{{ $item('admin.editions.categories.*') }}">Categories</a>
        <a href="{{ route('admin.editions.prizes.index', $current->id) }}" class="{{ $item('admin.editions.prizes.*') }}">Prizes</a>
    @endcan
    @can('judging.view')
        <a href="{{ route('admin.editions.jury.index', $current->id) }}" class="{{ $item('admin.editions.jury.*') }}">Jury</a>
    @endcan
@endif

@can('cms.view')
    <p class="mt-4 px-3 pb-1 text-[11px] uppercase tracking-wide text-gray-500">Content</p>
    <a href="{{ route('admin.pages.index') }}" class="{{ $item('admin.pages.*') }}">Pages</a>
    <a href="{{ route('admin.posts.index') }}" class="{{ $item('admin.posts.*') }}">News</a>
    <a href="{{ route('admin.faqs.index') }}" class="{{ $item('admin.faqs.*') }}">FAQ</a>
    <a href="{{ route('admin.terms.index') }}" class="{{ $item('admin.terms.*') }}">Terms &amp; policies</a>
    <a href="{{ route('admin.contact-messages.index') }}" class="{{ $item('admin.contact-messages.*') }}">Contact inbox</a>
@endcan

@can('settings.view')
    <p class="mt-4 px-3 pb-1 text-[11px] uppercase tracking-wide text-gray-500">System</p>
    <a href="{{ route('admin.settings.general') }}" class="{{ $item('admin.settings.*') }}">Settings</a>
@endcan

{{-- Later phases add their menu items here. --}}
