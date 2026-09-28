@extends('admin::layouts.app')

@section('title', 'Reports')

@section('content')
    @php($money = fn (int $amount, string $currency) => (new \App\Data\Money($amount, $currency))->format())

    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <label class="text-sm text-gray-600">From<input type="date" name="from" value="{{ $from->toDateString() }}" class="mt-1 block rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
            <label class="text-sm text-gray-600">To<input type="date" name="to" value="{{ $to->toDateString() }}" class="mt-1 block rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
            <x-admin::button variant="secondary">Apply</x-admin::button>
            <div class="flex gap-1 text-xs">
                @foreach (['7 days' => 6, '30 days' => 29, '90 days' => 89, '12 months' => 364] as $label => $days)
                    <a href="{{ route('admin.reports.index', ['from' => now()->subDays($days)->toDateString(), 'to' => now()->toDateString()]) }}" class="rounded-md border border-gray-200 bg-white px-2 py-1 text-gray-600 hover:border-accent hover:text-accent">{{ $label }}</a>
                @endforeach
            </div>
        </form>

        @can('reports.export')
            <form method="POST" action="{{ route('admin.reports.export') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                <input type="hidden" name="to" value="{{ $to->toDateString() }}">
                <select name="type" class="rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-sm" aria-label="Report">
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
                <select name="format" class="rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-sm" aria-label="Format">
                    @foreach (\App\Models\Export::FORMATS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <x-admin::button icon="upload">Export</x-admin::button>
            </form>
        @endcan
    </div>

    <p class="mb-4 text-sm text-gray-500">Orders paid and refunds processed between {{ $from->toFormattedDateString() }} and {{ $to->toFormattedDateString() }} (UTC). Currencies are never added together.</p>

    <div class="mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($totals as $row)
            <x-admin::card :title="$row['currency']">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-500">Gross ({{ number_format($row['orders']) }} orders)</dt><dd class="tabular-nums font-medium">{{ $money($row['gross'], $row['currency']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Discounts given</dt><dd class="tabular-nums">{{ $money($row['discount'], $row['currency']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Refunds</dt><dd class="tabular-nums text-red-700">−{{ $money($row['refunds'], $row['currency']) }}</dd></div>
                    <div class="flex justify-between border-t border-line pt-2 text-base"><dt class="font-semibold">Net</dt><dd class="tabular-nums font-semibold">{{ $money($row['net'], $row['currency']) }}</dd></div>
                </dl>
            </x-admin::card>
        @empty
            <x-admin::card class="md:col-span-2 xl:col-span-3"><x-admin::empty icon="money" title="No revenue in this period" /></x-admin::card>
        @endforelse
    </div>

    @foreach ($byDay as $currency => $days)
        @php($max = max([1, ...array_column($days, 'gross')]))
        <x-admin::card :title="'Revenue over time — '.$currency" class="mb-6">
            <div class="flex h-40 items-end gap-px" role="img" aria-label="Revenue per day in {{ $currency }}">
                @foreach ($days as $day)
                    <div class="group relative flex h-full flex-1 flex-col justify-end">
                        <div @class(['rounded-t group-hover:bg-accent', 'bg-accent/80' => $day['gross'] > 0, 'bg-gray-200' => $day['gross'] === 0]) style="height: {{ $day['gross'] > 0 ? max(2, round($day['gross'] / $max * 100)) : 1 }}%"></div>
                        <span class="pointer-events-none absolute -top-7 left-1/2 z-10 hidden -translate-x-1/2 rounded bg-ink px-1.5 py-0.5 text-[11px] whitespace-nowrap text-white group-hover:block">{{ $money($day['gross'], $currency) }} · {{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex justify-between text-[11px] text-gray-400">
                <span>{{ $days[0]['label'] }}</span>
                <span>{{ $days[count($days) - 1]['label'] }}</span>
            </div>
        </x-admin::card>
    @endforeach

    <div class="grid gap-6 xl:grid-cols-2">
        @foreach ([
            ['By gateway', $byGateway, 'gateway', 'orders', 'Orders'],
            ['By country', $byCountry, 'country', 'orders', 'Orders'],
            ['By category (entry fees before discounts)', $byCategory, 'category', 'entries', 'Entries'],
        ] as [$title, $rows, $key, $countKey, $countLabel])
            <x-admin::card :title="$title" :flush="true">
                @if ($rows === [])
                    <p class="px-5 py-4 text-sm text-gray-500">No data.</p>
                @else
                    <table>
                        <thead><tr><th>{{ ucfirst($key) }}</th><th class="text-right">{{ $countLabel }}</th><th class="text-right">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td>{{ $row[$key] }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($row[$countKey]) }}</td>
                                    <td class="text-right tabular-nums">{{ $money($row['gross'], $row['currency']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-admin::card>
        @endforeach

        <x-admin::card title="Coupons" :flush="true">
            @if ($byCoupon === [])
                <p class="px-5 py-4 text-sm text-gray-500">No coupon orders.</p>
            @else
                <table>
                    <thead><tr><th>Coupon</th><th class="text-right">Orders</th><th class="text-right">Discount</th><th class="text-right">Paid</th></tr></thead>
                    <tbody>
                        @foreach ($byCoupon as $row)
                            <tr>
                                <td class="font-mono">{{ $row['coupon'] }}</td>
                                <td class="text-right tabular-nums">{{ number_format($row['orders']) }}</td>
                                <td class="text-right tabular-nums">{{ $money($row['discount'], $row['currency']) }}</td>
                                <td class="text-right tabular-nums">{{ $money($row['gross'], $row['currency']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-admin::card>

        <x-admin::card title="Refunds" :flush="true" class="xl:col-span-2">
            @if ($refunds->isEmpty())
                <p class="px-5 py-4 text-sm text-gray-500">No refunds in this period.</p>
            @else
                <table>
                    <thead><tr><th>Order</th><th>Reason</th><th class="text-right">Amount</th><th class="text-right">Processed</th></tr></thead>
                    <tbody>
                        @foreach ($refunds as $refund)
                            <tr>
                                <td>
                                    @can('orders.view')
                                        <a href="{{ route('admin.orders.show', $refund->number) }}" class="font-mono hover:text-accent">{{ $refund->number }}</a>
                                    @else
                                        <span class="font-mono">{{ $refund->number }}</span>
                                    @endcan
                                </td>
                                <td class="max-w-md truncate text-gray-600">{{ $refund->reason }}</td>
                                <td class="text-right tabular-nums">{{ $money((int) $refund->amount, $refund->currency) }}</td>
                                <td class="whitespace-nowrap text-right text-xs text-gray-500">{{ \Illuminate\Support\Carbon::parse($refund->processed_at)->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-admin::card>
    </div>
@endsection
