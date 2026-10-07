@extends('admin::layouts.app')

@section('title', 'Analytics')

@section('header-actions')
    <form method="GET" action="{{ route('admin.analytics.index') }}" class="flex items-center gap-2">
        <label for="edition" class="sr-only">Edition</label>
        <select id="edition" name="edition" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm" data-autosubmit>
            @foreach ($editions as $option)
                <option value="{{ $option->id }}" @selected($option->id === $edition->id)>{{ $option->name }}</option>
            @endforeach
        </select>
        <noscript><x-admin::button size="sm" variant="secondary">Show</x-admin::button></noscript>
    </form>
@endsection

@section('content')
    @php
        $money = fn (int $amount, string $currency) => (new \App\Data\Money($amount, $currency))->format();
        $moneyList = fn (array $amounts) => $amounts === [] ? '—' : collect($amounts)->map(fn ($amount, $currency) => $money($amount, $currency))->implode(' · ');
        $csv = fn (string $section) => route('admin.analytics.csv', [$edition, $section]);
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-white px-5 py-3 text-sm text-gray-600 shadow-xs">
        <p>
            Figures come from the nightly aggregates (days in {{ $edition->timezone }}).
            @if ($stat?->computed_at)
                Last built <x-admin::local-time :at="$stat->computed_at" />.
            @else
                <span class="font-medium text-amber-700">Not built yet for this edition.</span>
            @endif
            @if ($stat?->deadline_on) Entry deadline: {{ $stat->deadline_on->format('j M Y') }}. @endif
        </p>
        <div class="flex items-center gap-2">
            @can('reports.export')
                <a href="{{ $csv('daily') }}" class="text-sm font-medium text-accent hover:underline">Day-by-day CSV</a>
            @endcan
            <form method="POST" action="{{ route('admin.analytics.refresh', $edition) }}">
                @csrf
                <x-admin::button size="sm" variant="secondary" icon="activity">Rebuild now</x-admin::button>
            </form>
        </div>
    </div>

    {{-- Key figures --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
        <x-admin::stat label="Paid entries" :value="number_format($stat->entries_paid ?? 0)" icon="photo" tone="accent" />
        <x-admin::stat label="Paying entrants" :value="number_format($stat->paying_users ?? 0)" icon="users" tone="blue" />
        <x-admin::stat label="Entries per paying entrant" :value="$stat?->averageEntriesPerPayingUser() !== null ? number_format($stat->averageEntriesPerPayingUser(), 2) : '—'" icon="chart" tone="violet" />
        <x-admin::stat label="Returning entrants" :value="$stat?->returningRate() !== null ? $stat->returningRate().' %' : '—'" icon="activity" tone="green" :hint="$stat ? number_format($stat->returning_users).' paid in an earlier edition' : null" />
        <x-admin::stat label="New accounts (season)" :value="number_format($totals['registrations'])" icon="user" tone="amber" />
        <x-admin::stat label="Visitors (season)" :value="number_format($totals['visitors'])" icon="eye" tone="gray" hint="Daily unique visitors, added up" />
    </div>

    {{-- Cumulative paid entries --}}
    <x-admin::card title="Paid entries over time" class="mb-6" description="Cumulative paid entries by days before the entry deadline (0), against earlier editions.">
        <x-slot:actions>
            @can('reports.export')<a href="{{ $csv('cumulative') }}" class="text-sm font-medium text-accent hover:underline">CSV</a>@endcan
        </x-slot:actions>
        @if (collect($cumulative)->every(fn ($s) => $s['points'] === []))
            <x-admin::empty icon="chart" title="No paid entries yet" :text="$stat?->deadline_on ? null : 'This edition has no entry deadline scheduled.'" />
        @else
            <x-admin::line-chart
                :series="collect($cumulative)->map(fn ($s) => ['label' => $s['edition'], 'points' => $s['points'], 'highlight' => $s['current']])->all()"
                x-label="days from the deadline" :mark-x="0" mark-label="Deadline" />
        @endif
    </x-admin::card>

    <div class="mb-6 grid gap-6 xl:grid-cols-2">
        {{-- Funnel --}}
        <x-admin::card title="Registration funnel" description="Accounts created during the season, step by step.">
            <x-slot:actions>
                @can('reports.export')<a href="{{ $csv('funnel') }}" class="text-sm font-medium text-accent hover:underline">CSV</a>@endcan
            </x-slot:actions>
            @if ($funnel === [] || $funnel[0]['users'] === 0)
                <x-admin::empty icon="users" title="No new accounts in this season" />
            @else
                <ol class="space-y-3">
                    @foreach ($funnel as $step)
                        <li>
                            <div class="mb-1 flex items-baseline justify-between gap-3 text-sm">
                                <span class="font-medium">{{ $step['step'] }}</span>
                                <span class="tabular-nums">
                                    {{ number_format($step['users']) }}
                                    @if ($step['of_previous'] !== null)<span class="text-xs text-gray-500">· {{ $step['of_previous'] }} % of previous</span>@endif
                                </span>
                            </div>
                            <div class="h-3 overflow-hidden rounded bg-gray-100">
                                <div class="h-full rounded bg-accent" style="width: {{ max(0.5, $step['of_registered'] ?? 0) }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ol>
                <p class="mt-4 text-xs text-gray-500">Returning entrants who registered in earlier seasons are not in the funnel; see “Returning entrants” above.</p>
            @endif
        </x-admin::card>

        {{-- Revenue --}}
        <x-admin::card title="Revenue by currency and gateway" :flush="true">
            <x-slot:actions>
                @can('reports.export')
                    <a href="{{ $csv('currencies') }}" class="text-sm font-medium text-accent hover:underline">Currencies CSV</a>
                    <a href="{{ $csv('gateways') }}" class="text-sm font-medium text-accent hover:underline">Gateways CSV</a>
                @endcan
            </x-slot:actions>
            @if ($totals['currencies'] === [])
                <x-admin::empty icon="money" title="No revenue yet" />
            @else
                <div class="overflow-x-auto">
                    <table class="text-sm">
                        <thead><tr><th>Currency</th><th class="text-right">Orders</th><th class="text-right">Gross</th><th class="text-right">Discounts</th><th class="text-right">Refunds</th><th class="text-right">Net</th></tr></thead>
                        <tbody>
                            @foreach ($totals['currencies'] as $row)
                                <tr>
                                    <td class="font-medium">{{ $row['currency'] }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($row['orders']) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($row['revenue'], $row['currency']) }}</td>
                                    <td class="text-right tabular-nums text-gray-500">{{ $money($row['discount'], $row['currency']) }}</td>
                                    <td class="text-right tabular-nums text-red-700">{{ $row['refunded'] > 0 ? '−'.$money($row['refunded'], $row['currency']) : '—' }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ $money($row['net'], $row['currency']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-line px-5 py-4">
                    <p class="mb-3 text-xs font-semibold tracking-wide text-gray-500 uppercase">By gateway</p>
                    @php($gatewayMax = max(1, ...array_column($gateways, 'orders')))
                    <ul class="space-y-2 text-sm">
                        @foreach ($gateways as $row)
                            <li class="grid grid-cols-[8rem_1fr_auto] items-center gap-3">
                                <span class="truncate">{{ $row['label'] }} <span class="text-xs text-gray-400">{{ $row['currency'] }}</span></span>
                                <span class="h-2 rounded bg-gray-100"><span class="block h-full rounded bg-accent/70" style="width: {{ $row['orders'] / $gatewayMax * 100 }}%"></span></span>
                                <span class="tabular-nums text-gray-600">{{ number_format($row['orders']) }} · {{ $money($row['revenue'], $row['currency']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-admin::card>
    </div>

    {{-- Countries --}}
    <x-admin::card title="Entries by country" class="mb-6" :flush="true">
        <x-slot:actions>
            @can('reports.export')<a href="{{ $csv('countries') }}" class="text-sm font-medium text-accent hover:underline">CSV</a>@endcan
        </x-slot:actions>
        <div class="grid gap-6 p-5 xl:grid-cols-[3fr_2fr]">
            <x-admin::world-map :values="$map" label="paid entries" />
            <div class="max-h-[26rem] overflow-y-auto">
                <table class="text-sm">
                    <thead class="sticky top-0 bg-white"><tr><th>Country</th><th class="text-right">New accounts</th><th class="text-right">Entries</th><th class="text-right">Paid</th></tr></thead>
                    <tbody>
                        @forelse ($countries as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                <td class="text-right tabular-nums text-gray-500">{{ number_format($row['registrations']) }}</td>
                                <td class="text-right tabular-nums text-gray-500">{{ number_format($row['entries_created']) }}</td>
                                <td class="text-right font-medium tabular-nums" title="{{ $moneyList($row['revenue']) }}">{{ number_format($row['entries_paid']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-gray-500">No data yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </x-admin::card>

    <div class="mb-6 grid gap-6 xl:grid-cols-2">
        {{-- Coupons --}}
        <x-admin::card title="Coupon performance" :flush="true">
            <x-slot:actions>
                @can('reports.export')<a href="{{ $csv('coupons') }}" class="text-sm font-medium text-accent hover:underline">CSV</a>@endcan
            </x-slot:actions>
            @if ($coupons === [])
                <x-admin::empty icon="money" title="No coupon was used" />
            @else
                <div class="overflow-x-auto">
                    <table class="text-sm">
                        <thead><tr><th>Code</th><th class="text-right">Uses</th><th class="text-right">Entries</th><th class="text-right">Discount given</th><th class="text-right">Revenue</th></tr></thead>
                        <tbody>
                            @foreach ($coupons as $row)
                                <tr>
                                    <td class="font-mono text-xs">{{ $row['coupon'] }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($row['uses']) }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($row['entries_paid']) }}</td>
                                    <td class="text-right tabular-nums text-gray-500">{{ $money($row['discount'], $row['currency']) }}</td>
                                    <td class="text-right font-medium tabular-nums">{{ $money($row['revenue'], $row['currency']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin::card>

        {{-- Categories --}}
        <x-admin::card title="Categories" :flush="true" description="Entry fees per category are before order discounts.">
            <x-slot:actions>
                @can('reports.export')<a href="{{ $csv('categories') }}" class="text-sm font-medium text-accent hover:underline">CSV</a>@endcan
            </x-slot:actions>
            <div class="overflow-x-auto">
                <table class="text-sm">
                    <thead><tr><th>Category</th><th class="text-right">Started</th><th class="text-right">Paid</th><th class="text-right">Fees</th></tr></thead>
                    <tbody>
                        @forelse ($categories as $row)
                            <tr>
                                <td>{{ $row['category'] }}</td>
                                <td class="text-right tabular-nums text-gray-500">{{ number_format($row['entries_created']) }}</td>
                                <td class="text-right font-medium tabular-nums">{{ number_format($row['entries_paid']) }}</td>
                                <td class="text-right tabular-nums">{{ $moneyList($row['fees']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-gray-500">No entries yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin::card>
    </div>

    {{-- Attribution --}}
    <div class="grid gap-6 xl:grid-cols-2">
        @foreach (['source' => [$sources, 'sources', 'Sources'], 'campaign' => [$campaigns, 'campaigns', 'Campaigns']] as $kind => [$rows, $section, $heading])
            <x-admin::card :title="$heading" :flush="true" description="Where new accounts first came from (UTM or referrer), and what they paid. Only visitors who accepted analytics cookies are attributed.">
                <x-slot:actions>
                    @can('reports.export')<a href="{{ $csv($section) }}" class="text-sm font-medium text-accent hover:underline">CSV</a>@endcan
                </x-slot:actions>
                <div class="overflow-x-auto">
                    <table class="text-sm">
                        <thead><tr><th>{{ ucfirst($kind) }}</th><th class="text-right">New accounts</th><th class="text-right">Paid orders</th><th class="text-right">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr>
                                    <td @class(['text-gray-500 italic' => str_starts_with($row['value'], '(')])>{{ $row['value'] }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($row['registrations']) }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($row['orders']) }}</td>
                                    <td class="text-right tabular-nums">{{ $moneyList($row['revenue']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-gray-500">No data yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-admin::card>
        @endforeach
    </div>
@endsection
