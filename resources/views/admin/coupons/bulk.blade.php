@extends('admin::layouts.app')

@section('title', 'Generate coupon codes')

@section('breadcrumb')
    <a href="{{ route('admin.editions.coupons.index', $edition) }}" class="hover:text-ink">Coupons</a> / Generate
@endsection

@section('content')
    <form method="POST" action="{{ route('admin.editions.coupons.bulk.store', $edition) }}" class="space-y-6">
        @csrf

        <x-admin::card title="Codes" description="Each code can be used once, by one photographer. After generating, download the batch as CSV.">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::input name="count" label="How many codes" type="number" min="1" max="5000" :value="old('count', 50)" required />
                <x-admin::input name="prefix" label="Prefix (optional)" :value="old('prefix')" maxlength="12" placeholder="PRESS" hint="Codes look like PRESS-7K3QX9AB." />
            </div>
        </x-admin::card>

        @include('admin::coupons.partials.fields', ['bulk' => true])

        <x-admin::button>Generate codes</x-admin::button>
    </form>
@endsection
