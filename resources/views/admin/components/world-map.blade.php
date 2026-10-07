{{--
    Choropleth world map rendered on the server from resources/data/world-map.php
    (scripts/build-world-map.mjs). `values`: ISO alpha-2 => number. Five shades of the
    accent colour by quantile; countries too small for a 1:110m map only appear in the table.
--}}
@props(['values' => [], 'label' => 'entries'])

@php
    $map = \App\Services\Analytics\WorldMap::data();
    /** @var array<string, string> $names */
    $names = config('countries');
    $sorted = collect($values)->filter(fn ($v) => $v > 0)->sort()->values();
    $breaks = $sorted->isEmpty() ? [] : collect([0.2, 0.4, 0.6, 0.8])->map(fn ($q) => $sorted[(int) floor(($sorted->count() - 1) * $q)])->all();
    $shade = function (int $value) use ($breaks): float {
        $level = 1;
        foreach ($breaks as $break) { if ($value > $break) { $level++; } }
        return [1 => 0.18, 2 => 0.35, 3 => 0.55, 4 => 0.75, 5 => 1.0][$level];
    };
@endphp

<figure {{ $attributes }}>
    <svg viewBox="0 0 {{ $map['width'] }} {{ $map['height'] }}" class="h-auto w-full" role="img" aria-label="Map of {{ $label }} by country">
        <path d="{{ $map['sphere'] }}" fill="#f8fafc" stroke="#e5e7eb" stroke-width="1" />
        @foreach ($map['paths'] as $code => $d)
            @php($value = (int) ($values[$code] ?? 0))
            <path d="{{ $d }}" stroke="#ffffff" stroke-width="0.5"
                @if ($value > 0) fill="var(--color-accent, #c8102e)" fill-opacity="{{ $shade($value) }}" @else fill="#e7e5e4" @endif>
                <title>{{ $names[$code] ?? $code }}: {{ number_format($value) }} {{ $label }}</title>
            </path>
        @endforeach
    </svg>
    @if ($sorted->isNotEmpty())
        <figcaption class="mt-2 flex items-center gap-2 text-xs text-gray-500">
            <span>Fewer</span>
            @foreach ([0.18, 0.35, 0.55, 0.75, 1.0] as $opacity)
                <span class="inline-block h-2.5 w-6 rounded-sm" style="background: var(--color-accent, #c8102e); opacity: {{ $opacity }}"></span>
            @endforeach
            <span>More {{ $label }}</span>
        </figcaption>
    @endif
</figure>
