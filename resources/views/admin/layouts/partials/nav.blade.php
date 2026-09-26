@php
    $item = fn (string $pattern) => request()->routeIs($pattern)
        ? 'block rounded px-3 py-2 bg-white/10 text-white'
        : 'block rounded px-3 py-2 hover:bg-white/10';
@endphp

<a href="{{ route('admin.dashboard') }}" class="{{ $item('admin.dashboard') }}">Dashboard</a>

@can('editions.view')
    <a href="{{ route('admin.editions.index') }}" class="{{ $item('admin.editions.*') }}">Editions</a>
@endcan

{{-- Later phases add their menu items here. --}}
