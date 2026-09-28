@extends('admin::layouts.app')

@section('title', 'Orders')

@section('content')
    @php
        $tone = ['paid' => 'green', 'pending' => 'blue', 'failed' => 'red', 'cancelled' => 'gray', 'expired' => 'gray', 'refunded' => 'amber', 'partially_refunded' => 'amber'];
    @endphp

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @forelse ($totals as $row)
            <x-admin::stat :label="'Paid ('.$row->currency.')'" :value="(new \App\Data\Money((int) $row->total, $row->currency))->format()" icon="money" tone="green" :hint="number_format($row->orders).' orders'" />
        @empty
            <x-admin::stat label="Paid orders" value="0" icon="money" tone="gray" />
        @endforelse
    </div>

    <form method="GET" class="mb-4 grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-7">
        <input name="q" value="{{ request('q') }}" placeholder="Order no., name or email" class="rounded-lg border border-gray-300 px-3 py-2 text-sm lg:col-span-2" aria-label="Search">
        <select name="status" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Status">
            <option value="">All statuses</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="gateway" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Gateway">
            <option value="">All gateways</option>
            @foreach ($gateways as $value => $label)
                <option value="{{ $value }}" @selected(request('gateway') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="currency" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Currency">
            <option value="">All currencies</option>
            @foreach (config('contest.currencies') as $currency)
                <option @selected(request('currency') === $currency)>{{ $currency }}</option>
            @endforeach
        </select>
        <input name="country" value="{{ request('country') }}" maxlength="2" placeholder="Country (BD)" class="rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase" aria-label="Country">
        <div class="flex gap-2 lg:col-span-7">
            <label class="flex items-center gap-2 text-sm text-gray-600">From <input type="date" name="from" value="{{ request('from') }}" class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
            <label class="flex items-center gap-2 text-sm text-gray-600">to <input type="date" name="to" value="{{ request('to') }}" class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
            <x-admin::button variant="secondary" class="ml-auto">Filter</x-admin::button>
        </div>
    </form>

    <x-admin::card :flush="true">
        @if ($orders->isEmpty())
            <x-admin::empty icon="money" title="No orders found" />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th>Order</th><th>Photographer</th><th>Entries</th><th>Gateway</th><th>Status</th><th class="text-right">Total</th><th class="text-right">Date</th></tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td><a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-semibold hover:text-accent">{{ $order->number }}</a></td>
                                <td>{{ $order->user?->name }} <span class="block text-xs text-gray-500">{{ $order->user?->email }} · {{ $order->user?->country }}</span></td>
                                <td class="tabular-nums">{{ $order->items_count }}</td>
                                <td class="text-gray-600">{{ $order->payments->first()?->gateway ?? ($order->total === 0 ? 'free' : '—') }}</td>
                                <td><x-admin::badge :tone="$tone[$order->status->value] ?? 'gray'">{{ $order->status->label() }}</x-admin::badge></td>
                                <td class="text-right tabular-nums">{{ $order->totalMoney()->format() }}</td>
                                <td class="text-right text-gray-500"><x-admin::local-time :at="$order->created_at" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line px-5 py-3">{{ $orders->links() }}</div>
        @endif
    </x-admin::card>
@endsection
