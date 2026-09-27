@extends('admin::layouts.app')

@section('title', 'Coupons')

@section('breadcrumb')
    <a href="{{ route('admin.editions.show', $edition) }}" class="hover:text-ink">{{ $edition->name }}</a> / Coupons
@endsection

@section('header-actions')
    @can('coupons.create')
        <x-admin::button variant="secondary" icon="plus" :href="route('admin.editions.coupons.bulk', $edition)">Generate codes</x-admin::button>
        <x-admin::button icon="plus" :href="route('admin.editions.coupons.create', $edition)">New coupon</x-admin::button>
    @endcan
@endsection

@section('content')
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Coupons" :value="number_format($coupons->total())" icon="money" tone="blue" />
        <x-admin::stat label="Uses (paid orders)" :value="number_format($discounts->sum('uses'))" icon="check" tone="green" />
        @forelse ($discounts as $row)
            <x-admin::stat :label="'Discount given ('.$row->currency.')'" :value="(new \App\Data\Money((int) $row->total, $row->currency))->format()" icon="chart" tone="violet" />
        @empty
            <x-admin::stat label="Discount given" value="—" icon="chart" tone="gray" hint="Counted when orders are paid" />
        @endforelse
    </div>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div>
            <label for="q" class="mb-1 block text-xs font-medium text-gray-600">Code</label>
            <input id="q" name="q" value="{{ request('q') }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase" placeholder="Search…">
        </div>
        @if ($batches->isNotEmpty())
            <div>
                <label for="batch" class="mb-1 block text-xs font-medium text-gray-600">Generated batch</label>
                <select id="batch" name="batch" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                    <option value="">All coupons</option>
                    @foreach ($batches as $batch)
                        <option value="{{ $batch->batch }}" @selected(request('batch') === $batch->batch)>{{ $batch->batch }} ({{ $batch->total }})</option>
                    @endforeach
                </select>
            </div>
        @endif
        <x-admin::button variant="secondary">Filter</x-admin::button>
        @if (request('batch'))
            <x-admin::button variant="secondary" icon="upload" :href="route('admin.editions.coupons.export', [$edition, 'batch' => request('batch')])">Download CSV</x-admin::button>
        @endif
    </form>

    <x-admin::card :flush="true">
        @if ($coupons->isEmpty())
            <x-admin::empty icon="money" title="No coupons yet" text="Create a coupon for a promotion, or generate single-use codes for partners." />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr><th>Code</th><th>Discount</th><th>Valid</th><th>Rules</th><th class="text-right">Used</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($coupons as $coupon)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.editions.coupons.show', [$edition, $coupon]) }}" class="font-mono font-semibold hover:text-accent">{{ $coupon->code }}</a>
                                    @unless ($coupon->is_active)
                                        <x-admin::badge class="ml-1">Off</x-admin::badge>
                                    @endunless
                                    @if ($coupon->description)
                                        <p class="text-xs text-gray-500">{{ $coupon->description }}</p>
                                    @endif
                                </td>
                                <td>{{ $coupon->summary() }}</td>
                                <td class="text-xs text-gray-600">
                                    @if ($coupon->starts_at || $coupon->ends_at)
                                        {{ $coupon->starts_at ? $edition->toLocal($coupon->starts_at)->format('j M Y') : '…' }} – {{ $coupon->ends_at ? $edition->toLocal($coupon->ends_at)->format('j M Y') : '…' }}
                                    @else
                                        Always
                                    @endif
                                </td>
                                <td class="text-xs text-gray-600">
                                    @if (! $coupon->combinable_with_early_bird) <x-admin::badge tone="amber">Not with early bird</x-admin::badge> @endif
                                    @if ($coupon->audience->value !== 'anyone') <x-admin::badge tone="blue">{{ $coupon->audience->label() }}</x-admin::badge> @endif
                                    @if ($coupon->min_entries > 0) <x-admin::badge>Min {{ $coupon->min_entries }} entries</x-admin::badge> @endif
                                    @if ($coupon->category_ids) <x-admin::badge>{{ count($coupon->category_ids) }} categories</x-admin::badge> @endif
                                    @if ($coupon->country_codes) <x-admin::badge>{{ implode(', ', $coupon->country_codes) }}</x-admin::badge> @endif
                                </td>
                                <td class="text-right tabular-nums">{{ $coupon->redemptions_count }}{{ $coupon->max_uses ? ' / '.$coupon->max_uses : '' }}</td>
                                <td class="text-right">
                                    @can('coupons.update')
                                        <a href="{{ route('admin.editions.coupons.edit', [$edition, $coupon]) }}" class="text-accent hover:underline">Edit</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line px-5 py-3">{{ $coupons->links() }}</div>
        @endif
    </x-admin::card>
@endsection
