{{--
    Server-rendered SVG line chart (no chart library). `series`: list of
    ['label' => string, 'points' => list<['x' => int, 'y' => int]>, 'highlight' => bool].
    `markX`: an x value to mark with a vertical line (e.g. the deadline, labelled `markLabel`).
--}}
@props(['series' => [], 'xLabel' => '', 'markX' => null, 'markLabel' => null, 'height' => 280])

@php
    $w = 800; $h = (int) $height; $left = 48; $right = 16; $top = 16; $bottom = 34;
    $points = collect($series)->flatMap(fn ($s) => $s['points']);
    $minX = (int) ($points->min('x') ?? 0); $maxX = (int) ($points->max('x') ?? 1);
    if ($markX !== null) { $minX = min($minX, (int) $markX); $maxX = max($maxX, (int) $markX); }
    if ($maxX === $minX) { $maxX = $minX + 1; }
    $rawMax = max(1, (int) ($points->max('y') ?? 1));
    $magnitude = 10 ** max(0, strlen((string) $rawMax) - 1);
    $maxY = (int) (ceil($rawMax / $magnitude) * $magnitude);
    $sx = fn ($x) => round($left + ($x - $minX) / ($maxX - $minX) * ($w - $left - $right), 1);
    $sy = fn ($y) => round($top + (1 - $y / $maxY) * ($h - $top - $bottom), 1);
    $span = $maxX - $minX;
    $step = $span > 300 ? 60 : ($span > 120 ? 30 : ($span > 40 ? 10 : 5));
    $palette = ['#9ca3af', '#c4b5a5', '#d1d5db'];
    $colors = [];
    $next = 0;
    foreach ($series as $i => $s) {
        $colors[$i] = ($s['highlight'] ?? false) ? 'var(--color-accent, #c8102e)' : $palette[$next++ % count($palette)];
    }
@endphp

<figure {{ $attributes }}>
    <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-auto w-full" role="img" aria-label="{{ collect($series)->pluck('label')->implode(', ') }}">
        @foreach (range(0, 4) as $i)
            @php($y = $maxY / 4 * $i)
            <line x1="{{ $left }}" x2="{{ $w - $right }}" y1="{{ $sy($y) }}" y2="{{ $sy($y) }}" stroke="#e5e7eb" stroke-width="1" />
            <text x="{{ $left - 8 }}" y="{{ $sy($y) + 4 }}" text-anchor="end" font-size="11" fill="#6b7280">{{ number_format($y) }}</text>
        @endforeach
        @for ($x = (int) (ceil($minX / $step) * $step); $x <= $maxX; $x += $step)
            <text x="{{ $sx($x) }}" y="{{ $h - $bottom + 18 }}" text-anchor="middle" font-size="11" fill="#6b7280">{{ $x }}</text>
        @endfor
        @if ($xLabel)
            <text x="{{ $w - $right }}" y="{{ $h - 2 }}" text-anchor="end" font-size="11" fill="#9ca3af">{{ $xLabel }}</text>
        @endif
        @if ($markX !== null)
            <line x1="{{ $sx($markX) }}" x2="{{ $sx($markX) }}" y1="{{ $top }}" y2="{{ $h - $bottom }}" stroke="#111827" stroke-width="1" stroke-dasharray="3 3" />
            @if ($markLabel)<text x="{{ $sx($markX) - 4 }}" y="{{ $top + 10 }}" text-anchor="end" font-size="11" fill="#111827">{{ $markLabel }}</text>@endif
        @endif
        @foreach (array_reverse($series, true) as $index => $line)
            @if (count($line['points']) > 0)
                <polyline fill="none" stroke="{{ $colors[$index] }}" stroke-width="{{ ($line['highlight'] ?? false) ? 2.5 : 1.75 }}" stroke-linejoin="round" stroke-linecap="round"
                    @unless ($line['highlight'] ?? false) stroke-dasharray="5 4" @endunless
                    points="{{ collect($line['points'])->map(fn ($p) => $sx($p['x']).','.$sy($p['y']))->implode(' ') }}">
                    <title>{{ $line['label'] }}: {{ number_format(collect($line['points'])->last()['y'] ?? 0) }}</title>
                </polyline>
            @endif
        @endforeach
    </svg>
    <figcaption class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-gray-600">
        @foreach ($series as $index => $line)
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-block h-0.5 w-5" style="background: {{ $colors[$index] }}"></span>
                {{ $line['label'] }} <span class="tabular-nums text-gray-400">{{ number_format(collect($line['points'])->last()['y'] ?? 0) }}</span>
            </span>
        @endforeach
    </figcaption>
</figure>
