@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.moderation.update') }}" class="max-w-4xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Reason templates" description="Offered in the reject and disqualify forms (Admin → Entries). One reason per line; staff can still edit the text before sending. The reason is emailed to the entrant.">
            <div class="grid gap-6 md:grid-cols-2">
                <x-admin::textarea name="reject_reasons" label="Reject" rows="10" class="font-sans" :value="implode(PHP_EOL, $settings->reject_reasons)" />
                <x-admin::textarea name="disqualify_reasons" label="Disqualify" rows="10" class="font-sans" :value="implode(PHP_EOL, $settings->disqualify_reasons)" />
            </div>
        </x-admin::card>

        @can('settings.update')
            <x-admin::button icon="check">Save</x-admin::button>
        @endcan
    </form>
@endsection
