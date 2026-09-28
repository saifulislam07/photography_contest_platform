@extends('admin::layouts.app')

@section('title', 'Emails')

@section('content')
    @include('admin::emails.partials.tabs')

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Sent (30 days)" :value="number_format($counts['sent'] ?? 0)" icon="mail" tone="green" />
        <x-admin::stat label="Bounced / complaints" :value="number_format(($counts['bounced'] ?? 0) + ($counts['complained'] ?? 0))" icon="warning" tone="amber" />
        <x-admin::stat label="Stopped (suppressed)" :value="number_format($counts['suppressed'] ?? 0)" icon="warning" tone="gray" />
        <x-admin::stat label="Skipped (opted out / off)" :value="number_format(($counts['opted_out'] ?? 0) + ($counts['disabled'] ?? 0))" icon="bell" tone="gray" />
    </div>

    <form method="GET" class="mb-4 grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
        <input name="q" value="{{ request('q') }}" placeholder="Email or subject" class="rounded-lg border border-gray-300 px-3 py-2 text-sm lg:col-span-2" aria-label="Search">
        <select name="status" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Status">
            <option value="">All statuses</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <select name="template" class="min-w-0 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Template">
                <option value="">All templates</option>
                @foreach ($templates as $key)
                    <option value="{{ $key }}" @selected(request('template') === $key)>{{ $key }}</option>
                @endforeach
            </select>
            <x-admin::button variant="secondary">Filter</x-admin::button>
        </div>
    </form>

    <x-admin::card :flush="true">
        @if ($logs->isEmpty())
            <x-admin::empty icon="mail" title="No emails logged yet" text="Every email the platform sends or stops appears here." />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th>Recipient</th><th>Subject</th><th>Template</th><th>Status</th><th class="text-right">When</th></tr></thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td>{{ $log->email }} @if ($log->user)<span class="block text-xs text-gray-500">{{ $log->user->name }}</span>@endif</td>
                                <td class="max-w-sm">
                                    <span class="block truncate">{{ $log->subject }}</span>
                                    @if ($log->error)<span class="block truncate text-xs text-red-600" title="{{ $log->error }}">{{ $log->error }}</span>@endif
                                </td>
                                <td class="font-mono text-xs text-gray-600">{{ $log->template_key ?? '—' }}</td>
                                <td><x-admin::badge :tone="$log->status->tone()">{{ $log->status->label() }}</x-admin::badge></td>
                                <td class="whitespace-nowrap text-right text-xs text-gray-500" title="{{ $log->created_at->copy()->utc()->format('Y-m-d H:i') }} UTC">{{ $log->created_at->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line px-5 py-3">{{ $logs->links() }}</div>
        @endif
    </x-admin::card>
@endsection
