@extends('admin::layouts.app')

@section('title', "Order {$order->number}")

@section('breadcrumb')
    <a href="{{ route('admin.orders.index') }}" class="hover:text-ink">Orders</a> / {{ $order->number }}
@endsection

@section('header-actions')
    @can('orders.verify')
        @if ($order->payments->contains(fn ($p) => $p->status->isOpen()))
            <form method="POST" action="{{ route('admin.orders.verify', $order) }}">
                @csrf
                <x-admin::button variant="secondary" icon="check">Verify with gateway</x-admin::button>
            </form>
        @endif
    @endcan
@endsection

@section('content')
    @php
        $tone = ['paid' => 'green', 'pending' => 'blue', 'failed' => 'red', 'cancelled' => 'gray', 'expired' => 'gray', 'refunded' => 'amber', 'partially_refunded' => 'amber', 'succeeded' => 'green', 'initiated' => 'blue'];
    @endphp

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Status" :value="$order->status->label()" icon="check" :tone="($tone[$order->status->value] ?? 'gray') === 'green' ? 'green' : 'amber'" />
        <x-admin::stat label="Total" :value="$money($order->total)" icon="money" tone="blue" :hint="$order->discount ? 'Discount '.$money($order->discount).($order->coupon ? ' ('.$order->coupon->code.')' : '') : null" />
        <x-admin::stat label="Refunded" :value="$money($order->refundedAmount())" icon="money" tone="violet" />
        <x-admin::stat label="Photographer" :value="$order->user->name" icon="user" tone="gray" :hint="$order->user->email.' · '.$order->user->country" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-admin::card title="Entries" :flush="true">
                <table>
                    <thead><tr><th>Code</th><th>Title</th><th>Category</th><th>Status</th><th class="text-right">Fee</th></tr></thead>
                    <tbody>
                        @foreach ($order->items as $item)
                            <tr>
                                <td class="font-mono text-xs">{{ $item->entry?->code }}</td>
                                <td>{{ $item->entry?->title ?: 'Untitled' }}</td>
                                <td class="text-gray-600">{{ $item->entry?->category?->name }}</td>
                                <td><x-admin::badge>{{ $item->entry?->status->label() }}</x-admin::badge></td>
                                <td class="text-right tabular-nums">{{ $money($item->amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-admin::card>

            <x-admin::card title="Payments" :flush="true">
                @forelse ($order->payments as $payment)
                    <details class="border-b border-gray-100 px-5 py-3 last:border-0">
                        <summary class="flex cursor-pointer flex-wrap items-center gap-3 text-sm">
                            <x-admin::badge :tone="$tone[$payment->status->value] ?? 'gray'">{{ ucfirst($payment->status->value) }}</x-admin::badge>
                            <span class="font-medium">{{ config("payments.gateways.{$payment->gateway}.label", $payment->gateway) }}</span>
                            <span class="font-mono text-xs text-gray-500">{{ $payment->gateway_transaction_id }}</span>
                            <span class="ml-auto tabular-nums">{{ $payment->money()->format() }}</span>
                            <x-admin::local-time :at="$payment->created_at" class="text-xs" />
                        </summary>
                        <div class="mt-3 grid gap-3 md:grid-cols-2">
                            <div>
                                <p class="mb-1 text-xs font-semibold text-gray-500 uppercase">Request (redacted)</p>
                                <pre class="max-h-64 overflow-auto rounded-lg bg-gray-50 p-3 text-xs">{{ json_encode($payment->raw_request, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                            </div>
                            <div>
                                <p class="mb-1 text-xs font-semibold text-gray-500 uppercase">Response (redacted)</p>
                                <pre class="max-h-64 overflow-auto rounded-lg bg-gray-50 p-3 text-xs">{{ json_encode($payment->raw_response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                            </div>
                        </div>
                    </details>
                @empty
                    <x-admin::empty icon="money" title="No gateway payment" text="{{ $order->total === 0 ? 'Free order (fee waiver).' : 'The entrant has not reached the gateway yet.' }}" />
                @endforelse
            </x-admin::card>

            <x-admin::card title="Timeline">
                <ol class="relative space-y-3 border-l border-line pl-5 text-sm">
                    @foreach ($activity as $entry)
                        <li>
                            <p>{{ $entry->description }}</p>
                            <p class="text-xs text-gray-500">{{ $entry->causer?->name ?? 'System' }} · <x-admin::local-time :at="$entry->created_at" /></p>
                        </li>
                    @endforeach
                    @foreach ($order->refunds as $refund)
                        <li>
                            <p>Refund {{ $refund->money()->format() }} — <x-admin::badge :tone="$refund->status->value === 'succeeded' ? 'green' : ($refund->status->value === 'failed' ? 'red' : 'blue')">{{ $refund->status->value }}</x-admin::badge></p>
                            <p class="text-xs text-gray-500">{{ $refund->reason }} · {{ $refund->requestedBy?->name }}@if ($refund->failure_reason) · {{ $refund->failure_reason }}@endif</p>
                        </li>
                    @endforeach
                </ol>
            </x-admin::card>
        </div>

        <div class="space-y-6">
            <x-admin::card title="Documents">
                <ul class="space-y-2 text-sm">
                    @forelse ($order->invoices as $invoice)
                        <li class="flex items-center justify-between gap-3">
                            <span>{{ $invoice->type->label() }} <span class="font-mono text-xs">{{ $invoice->number }}</span></span>
                            @if ($invoice->path)
                                <a href="{{ route('admin.invoices.download', $invoice) }}" class="text-accent hover:underline">PDF</a>
                            @else
                                <span class="text-xs text-gray-500">generating…</span>
                            @endif
                        </li>
                    @empty
                        <li class="text-gray-500">Issued once the order is paid.</li>
                    @endforelse
                </ul>
            </x-admin::card>

            @can('refunds.issue')
                @if (in_array($order->status->value, ['paid', 'partially_refunded'], true) && $refundable > 0)
                    <x-admin::card title="Refund" description="Sent back through the original gateway. A full refund withdraws the entries.">
                        @if ($outsideRefundWindow)
                            <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                Paid more than {{ $refundWindowDays }} days ago — outside the refund policy window. You can still refund.
                            </p>
                        @endif
                        <form method="POST" action="{{ route('admin.orders.refund', $order) }}" class="space-y-4"
                              data-confirm="Refund this amount to the entrant? This cannot be undone." data-confirm-button="Refund">
                            @csrf
                            <x-admin::input name="amount" :label="'Amount ('.$order->currency.')'" type="number" step="0.01" min="0.01"
                                :value="number_format($refundable / 100, 2, '.', '')" :hint="'Up to '.$money($refundable).'.'" required />
                            <x-admin::input name="reason" label="Reason" required maxlength="500" />
                            <x-admin::button variant="danger">Refund</x-admin::button>
                        </form>
                    </x-admin::card>
                @endif
            @endcan
        </div>
    </div>
@endsection
