@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Uploads (all)" :value="number_format($totals['total'])" icon="upload" tone="blue" />
        <x-admin::stat label="Ready photos" :value="number_format($totals['byStatus']['ready'] ?? 0)" icon="photo" tone="green" />
        <x-admin::stat label="Originals stored" :value="\Illuminate\Support\Number::fileSize($totals['bytes'], 1)" icon="storage" tone="violet" hint="Ready uploads only" />
        <x-admin::stat label="Rejected / failed" :value="number_format(($totals['byStatus']['rejected'] ?? 0) + ($totals['byStatus']['failed'] ?? 0))" icon="warning" tone="amber" />
    </div>

    <x-admin::card title="Disks" description="Credentials live in the .env file (see docs/storage.md) and are never shown here.">
        @can('settings.update')
            <x-slot:actions>
                <form method="POST" action="{{ route('admin.settings.storage.test') }}">
                    @csrf
                    <x-admin::button size="sm" icon="check">Test all</x-admin::button>
                </form>
            </x-slot:actions>
        @endcan

        <div class="divide-y divide-line">
            @foreach ($disks as $disk => $info)
                @php($probe = $probes[$disk] ?? null)
                <div class="flex flex-col gap-4 py-4 first:pt-0 last:pb-0 md:flex-row md:items-start">
                    <div class="md:w-64">
                        <p class="font-mono text-sm font-semibold">{{ $disk }}</p>
                        @foreach ($info['roles'] as $role)
                            <p class="text-sm text-gray-500">{{ $role }}</p>
                        @endforeach
                    </div>
                    <dl class="grid min-w-0 flex-1 grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                        @foreach ($info['config'] as $key => $value)
                            <dt class="text-gray-500">{{ $key }}</dt>
                            <dd class="truncate font-mono text-xs leading-5" title="{{ $value }}">{{ $value }}</dd>
                        @endforeach
                    </dl>
                    <div class="md:w-64 md:text-right">
                        @if ($probe)
                            <x-admin::badge :tone="$probe['ok'] ? 'green' : 'red'">{{ $probe['ok'] ? 'Connected' : 'Failed' }} · {{ $probe['ms'] }} ms</x-admin::badge>
                            <p class="mt-1 text-xs break-words text-gray-500">{{ $probe['message'] }}</p>
                        @endif
                        @can('settings.update')
                            <form method="POST" action="{{ route('admin.settings.storage.test') }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="disk" value="{{ $disk }}">
                                <x-admin::button size="sm" variant="secondary">Test connection</x-admin::button>
                            </form>
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>
    </x-admin::card>

    <x-admin::card title="Uploads by status" class="mt-6" :flush="true">
        <table>
            <thead><tr><th>Status</th><th class="text-right">Uploads</th></tr></thead>
            <tbody>
                @foreach ($totals['byStatus'] as $status => $count)
                    <tr><td>{{ \Illuminate\Support\Str::headline($status) }}</td><td class="text-right tabular-nums">{{ number_format($count) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </x-admin::card>
@endsection
