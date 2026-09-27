@props(['variant' => 'primary', 'href' => null, 'size' => 'md', 'icon' => null])

@php
    $classes = match ($variant) {
        'secondary' => 'border border-gray-300 bg-white text-gray-800 hover:bg-gray-50',
        'ghost' => 'text-gray-600 hover:bg-gray-100 hover:text-ink',
        'danger' => 'bg-red-600 text-white hover:bg-red-700',
        'danger-outline' => 'border border-red-200 bg-white text-red-700 hover:bg-red-50',
        default => 'bg-accent text-white hover:bg-accent-dark',
    };
    $sizing = $size === 'sm' ? 'gap-1.5 px-3 py-1.5 text-xs' : 'gap-2 px-4 py-2 text-sm';
    $classes = "inline-flex items-center justify-center rounded-lg font-medium shadow-xs transition focus:outline-none focus-visible:ring-4 focus-visible:ring-accent/20 disabled:opacity-50 {$sizing} {$classes}";
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>@if ($icon)<x-admin::icon :name="$icon" size="size-4" />@endif{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit'])->class($classes) }}>@if ($icon)<x-admin::icon :name="$icon" size="size-4" />@endif{{ $slot }}</button>
@endif
