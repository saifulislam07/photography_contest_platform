@extends('admin::layouts.app')

@section('title', $coupon->exists ? "Coupon {$coupon->code}" : 'New coupon')

@section('breadcrumb')
    <a href="{{ route('admin.editions.coupons.index', $edition) }}" class="hover:text-ink">Coupons</a> / {{ $coupon->exists ? $coupon->code : 'New' }}
@endsection

@section('content')
    <form method="POST" action="{{ $coupon->exists ? route('admin.editions.coupons.update', [$edition, $coupon]) : route('admin.editions.coupons.store', $edition) }}" class="space-y-6">
        @csrf
        @if ($coupon->exists) @method('PUT') @endif

        <x-admin::card title="Code">
            <x-admin::input name="code" label="Code" :value="$coupon->code" required maxlength="40" class="font-mono uppercase"
                hint="Letters, numbers, - and _. Photographers can type it in any case." />
        </x-admin::card>

        @include('admin::coupons.partials.fields')

        <div class="flex flex-wrap gap-3">
            <x-admin::button>{{ $coupon->exists ? 'Save coupon' : 'Create coupon' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.editions.coupons.index', $edition)">Cancel</x-admin::button>
        </div>
    </form>

    @if ($coupon->exists)
        @can('coupons.delete')
            <form method="POST" action="{{ route('admin.editions.coupons.destroy', [$edition, $coupon]) }}" class="mt-8" data-confirm="Delete coupon {{ $coupon->code }}?">
                @csrf
                @method('DELETE')
                <x-admin::button variant="danger-outline" icon="trash">Delete coupon</x-admin::button>
            </form>
        @endcan
    @endif
@endsection
