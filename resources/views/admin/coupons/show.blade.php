@extends('admin::layouts.app')

@section('title', "Coupon {$coupon->code}")

@section('breadcrumb')
    <a href="{{ route('admin.editions.coupons.index', $edition) }}" class="hover:text-ink">Coupons</a> / {{ $coupon->code }}
@endsection

@section('header-actions')
    @can('coupons.update')
        <x-admin::button variant="secondary" icon="pencil" :href="route('admin.editions.coupons.edit', [$edition, $coupon])">Edit</x-admin::button>
    @endcan
@endsection

@section('content')
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Discount" :value="$coupon->summary()" icon="money" tone="accent" />
        <x-admin::stat label="Uses" :value="$totals->sum('uses').($coupon->max_uses ? ' / '.$coupon->max_uses : '')" icon="check" tone="green" />
        <x-admin::stat label="Held by pending checkouts" :value="$reserved" icon="clock" tone="amber" />
        @foreach ($totals as $row)
            <x-admin::stat :label="'Discount given ('.$row->currency.')'" :value="(new \App\Data\Money((int) $row->total, $row->currency))->format()" icon="chart" tone="violet" />
        @endforeach
    </div>

    <x-admin::card title="Redemptions" :flush="true">
        @if ($redemptions->isEmpty())
            <x-admin::empty icon="money" title="Not used yet" text="Uses appear here once an order with this code is paid." />
        @else
            <table>
                <thead><tr><th>Photographer</th><th>Order</th><th class="text-right">Discount</th><th class="text-right">Date</th></tr></thead>
                <tbody>
                    @foreach ($redemptions as $redemption)
                        <tr>
                            <td>{{ $redemption->user?->name }} <span class="text-xs text-gray-500">{{ $redemption->user?->email }}</span></td>
                            <td class="font-mono text-xs">{{ $redemption->order_id ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ (new \App\Data\Money($redemption->amount, $redemption->currency))->format() }}</td>
                            <td class="text-right text-gray-500"><x-admin::local-time :at="$redemption->created_at" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="border-t border-line px-5 py-3">{{ $redemptions->links() }}</div>
        @endif
    </x-admin::card>
@endsection
