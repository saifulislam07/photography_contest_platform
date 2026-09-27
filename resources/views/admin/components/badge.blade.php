@props(['tone' => 'gray'])

@php
    $tones = [
        'gray' => 'bg-gray-100 text-gray-700 ring-gray-200',
        'green' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'red' => 'bg-red-50 text-red-700 ring-red-200',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'blue' => 'bg-blue-50 text-blue-700 ring-blue-200',
        'violet' => 'bg-violet-50 text-violet-700 ring-violet-200',
        'accent' => 'bg-accent text-white ring-accent',
    ];
@endphp

<span {{ $attributes->class('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset '.($tones[$tone] ?? $tones['gray'])) }}>{{ $slot }}</span>
