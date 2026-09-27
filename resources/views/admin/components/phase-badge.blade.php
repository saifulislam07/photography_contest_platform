@props(['phase', 'forced' => false])

@php
    /** @var \App\Enums\EditionPhase $phase */
    $tone = match (true) {
        $phase->acceptsSubmissions() => 'green',
        $phase === \App\Enums\EditionPhase::Draft => 'gray',
        $phase === \App\Enums\EditionPhase::Judging => 'violet',
        default => 'blue',
    };
@endphp

<x-admin::badge :tone="$tone" {{ $attributes }}>
    <span class="size-1.5 rounded-full bg-current"></span>
    {{ $phase->label() }}
    @if ($forced)
        <span class="rounded bg-amber-500 px-1 text-[10px] uppercase text-white" title="Manually forced">forced</span>
    @endif
</x-admin::badge>
