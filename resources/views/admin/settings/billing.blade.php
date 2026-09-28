@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.billing.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Organizer" description="Printed on every invoice and credit note.">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::input name="organizer_name" label="Legal name" :value="$settings->organizer_name" required maxlength="150" />
                <x-admin::input name="organizer_email" label="Billing email" type="email" :value="$settings->organizer_email" required />
                <x-admin::textarea name="organizer_address" label="Address" rows="3" :value="$settings->organizer_address" required class="font-sans" />
                <x-admin::input name="tax_id" label="Tax / VAT / BIN number" :value="$settings->tax_id" maxlength="60" />
                <div class="md:col-span-2">
                    <x-admin::input name="invoice_footer" label="Invoice footer" :value="$settings->invoice_footer" maxlength="500" />
                </div>
            </div>
        </x-admin::card>

        <x-admin::card title="Refund policy">
            <x-admin::input name="refund_window_days" label="Refund window (days after payment)" type="number" min="0" max="365" :value="$settings->refund_window_days" required
                hint="Refunds after this get a warning for finance; they are not blocked." />
        </x-admin::card>

        @can('settings.update')
            <x-admin::button>Save</x-admin::button>
        @endcan
    </form>
@endsection
