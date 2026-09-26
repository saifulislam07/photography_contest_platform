@props(['phase', 'forced' => false])

@php
    /** @var \App\Enums\EditionPhase $phase */
    $color = match (true) {
        $phase->acceptsSubmissions() => 'bg-green-100 text-green-800',
        $phase === \App\Enums\EditionPhase::Draft => 'bg-gray-100 text-gray-700',
        $phase === \App\Enums\EditionPhase::Judging => 'bg-purple-100 text-purple-800',
        default => 'bg-blue-100 text-blue-800',
    };
@endphp

<span {{ $attributes->class("inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium {$color}") }}>
    {{ $phase->label() }}
    @if ($forced)
        <span class="rounded bg-amber-500 px-1 text-[10px] uppercase text-white" title="Manually forced">forced</span>
    @endif
</span>
