@props(['variant' => 'primary', 'href' => null])

@php
    $classes = match ($variant) {
        'secondary' => 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50',
        'danger' => 'bg-red-600 text-white hover:bg-red-700',
        default => 'bg-accent text-white hover:opacity-90',
    };
    $classes = "inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-medium shadow-sm {$classes}";
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit'])->class($classes) }}>{{ $slot }}</button>
@endif
