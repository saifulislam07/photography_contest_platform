@props(['label', 'value', 'icon' => null, 'hint' => null, 'href' => null, 'tone' => 'accent'])

@php
    $tones = [
        'accent' => 'bg-accent/10 text-accent',
        'blue' => 'bg-blue-50 text-blue-600',
        'green' => 'bg-emerald-50 text-emerald-600',
        'amber' => 'bg-amber-50 text-amber-600',
        'violet' => 'bg-violet-50 text-violet-600',
        'red' => 'bg-red-50 text-red-600',
        'gray' => 'bg-gray-100 text-gray-600',
    ];
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['flex items-start gap-4 rounded-xl border border-line bg-white p-5 shadow-xs', 'transition hover:border-gray-300 hover:shadow-sm' => $href]) }}>
    @if ($icon)
        <span class="grid size-11 shrink-0 place-items-center rounded-lg {{ $tones[$tone] ?? $tones['accent'] }}">
            <x-admin::icon :name="$icon" />
        </span>
    @endif
    <div class="min-w-0">
        <p class="text-sm text-gray-500">{{ $label }}</p>
        <p class="mt-1 text-2xl font-semibold tracking-tight tabular-nums">{{ $value }}</p>
        @if ($hint)
            <p class="mt-1 truncate text-xs text-gray-500">{{ $hint }}</p>
        @endif
    </div>
</{{ $tag }}>
