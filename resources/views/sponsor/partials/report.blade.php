{{-- A sponsor's exposure in one edition (SponsorReport::build). Used by the admin and the sponsor area. --}}
@php($t = $report['totals'])
<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <x-admin::stat label="Impressions" :value="number_format($t['impressions'])" icon="eye" tone="blue" />
    <x-admin::stat label="Clicks to your website" :value="number_format($t['clicks'])" icon="external" tone="green" />
    <x-admin::stat label="Click-through rate" :value="$t['ctr'] === null ? '—' : $t['ctr'].'%'" icon="chart" tone="violet" />
</div>

<div class="grid gap-6 xl:grid-cols-3">
    <x-admin::card title="Last 30 days" description="Impressions per day (bars); clicks in the tooltip." class="xl:col-span-2">
        <div class="flex h-44 items-end gap-[3px]" role="img" aria-label="Impressions per day over the last 30 days">
            @foreach ($report['daily'] as $day)
                <div class="group relative flex-1">
                    <div class="w-full rounded-t bg-accent/70 transition group-hover:bg-accent" style="height: {{ max(2, round($day['impressions'] / $report['peak'] * 168)) }}px"></div>
                    <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded bg-ink px-2 py-1 text-[11px] text-white group-hover:block">
                        {{ \Carbon\Carbon::parse($day['date'])->format('j M') }}: {{ number_format($day['impressions']) }} impr. · {{ number_format($day['clicks']) }} clicks
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-2 flex justify-between text-[11px] text-gray-400">
            <span>{{ \Carbon\Carbon::parse($report['daily'][0]['date'])->format('j M') }}</span>
            <span>{{ \Carbon\Carbon::parse(end($report['daily'])['date'])->format('j M') }}</span>
        </div>
    </x-admin::card>

    <x-admin::card title="Your sponsorship">
        <dl class="space-y-3 text-sm">
            <div><dt class="text-gray-500">Edition</dt><dd class="font-medium">{{ $report['edition']->name }}</dd></div>
            @if ($report['context'])
                <div>
                    <dt class="text-gray-500">The edition</dt>
                    <dd class="font-medium">{{ number_format($report['context']['visitors']) }} visitors · {{ number_format($report['context']['entries']) }} entries · {{ number_format($report['context']['countries']) }} countries</dd>
                </div>
            @endif
            <div><dt class="text-gray-500">Tier</dt><dd class="font-medium">{{ $report['tier'] ?? '—' }}</dd></div>
            <div>
                <dt class="text-gray-500">Shown in</dt>
                <dd class="mt-1 flex flex-wrap gap-1.5">
                    @forelse ($report['placements'] as $placement)
                        <x-admin::badge tone="gray">{{ \App\Enums\SponsorPlacement::tryFrom($placement)?->label() ?? $placement }}</x-admin::badge>
                    @empty
                        <span class="text-gray-500">The Sponsors page</span>
                    @endforelse
                </dd>
            </div>
            <div><dt class="text-gray-500">Last updated</dt><dd>{{ $report['updated'] ? \Carbon\Carbon::parse($report['updated'])->diffForHumans() : 'no data yet' }}</dd></div>
        </dl>
    </x-admin::card>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <x-admin::card title="By placement" :flush="true">
        <table class="text-sm">
            <thead><tr><th>Placement</th><th class="text-right">Impressions</th><th class="text-right">Clicks</th><th class="text-right">CTR</th></tr></thead>
            <tbody>
                @forelse ($report['byPlacement'] as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['impressions']) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['clicks']) }}</td>
                        <td class="text-right tabular-nums">{{ $row['ctr'] === null ? '—' : $row['ctr'].'%' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-gray-500">No data yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-admin::card>

    <x-admin::card title="By month" :flush="true">
        <table class="text-sm">
            <thead><tr><th>Month</th><th class="text-right">Impressions</th><th class="text-right">Clicks</th></tr></thead>
            <tbody>
                @forelse ($report['byMonth'] as $row)
                    <tr>
                        <td>{{ $row['month'] }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['impressions']) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['clicks']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-gray-500">No data yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-admin::card>
</div>

<p class="mt-4 text-xs text-gray-500">Counts only: we record how often a logo was shown and clicked per day and placement — never who saw or clicked it. Figures are updated once a day.</p>
