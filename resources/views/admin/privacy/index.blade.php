@extends('admin::layouts.app')

@section('title', 'Privacy requests')

@section('content')
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Deletions scheduled" :value="number_format($counts['scheduled'])" icon="clock" tone="amber" />
        <x-admin::stat label="Exports (30 days)" :value="number_format($counts['exports'])" icon="upload" tone="blue" />
        <x-admin::stat label="Accounts deleted" :value="number_format($counts['deleted'])" icon="trash" tone="gray" />
        <x-admin::stat label="Guardian consents pending" :value="number_format($counts['guardians'])" icon="users" tone="violet" />
    </div>

    <form method="GET" class="mb-4 flex flex-wrap gap-3 rounded-xl border border-line bg-white p-4">
        <select name="type" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Type">
            <option value="">All requests</option>
            @foreach ($types as $type)
                <option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
        <select name="status" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Status">
            <option value="">All statuses</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <x-admin::button variant="secondary">Filter</x-admin::button>
    </form>

    <x-admin::card :flush="true" class="mb-6">
        @if ($requests->isEmpty())
            <x-admin::empty icon="check" title="No privacy requests" />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th>Request</th><th>User</th><th>Status</th><th>Dates</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($requests as $item)
                            <tr>
                                <td class="font-medium">{{ $item->type->label() }}
                                    @if ($item->outcome)<span class="block text-xs text-gray-500">{{ $item->outcome === 'anonymized' ? 'Anonymised (paid records kept)' : 'Fully deleted' }}</span>@endif
                                </td>
                                <td>
                                    @if ($item->user)
                                        @can('users.view')
                                            <a href="{{ route('admin.users.show', $item->user) }}" class="hover:text-accent">{{ $item->user->name }}</a>
                                        @else
                                            {{ $item->user->name }}
                                        @endcan
                                        <span class="block text-xs text-gray-500">{{ $item->user->email }}</span>
                                    @else
                                        <span class="text-gray-500">Deleted account</span>
                                    @endif
                                </td>
                                <td>
                                    <x-admin::badge :tone="$item->status->tone()">{{ $item->status->label() }}</x-admin::badge>
                                    @if ($item->error)<span class="block max-w-xs truncate text-xs text-red-600" title="{{ $item->error }}">{{ $item->error }}</span>@endif
                                </td>
                                <td class="text-xs text-gray-600">
                                    Requested {{ $item->created_at?->diffForHumans() }}
                                    @if ($item->scheduled_for && $item->status->value === 'scheduled')<span class="block">Runs {{ $item->scheduled_for->diffForHumans() }}</span>@endif
                                    @if ($item->completed_at)<span class="block">Done {{ $item->completed_at->diffForHumans() }}</span>@endif
                                </td>
                                <td class="text-right">
                                    @if ($item->status->value === 'scheduled')
                                        @can('privacy.manage')
                                            <form method="POST" action="{{ route('admin.privacy.cancel', $item) }}" data-confirm="Cancel this account deletion? Tell the user you did.">
                                                @csrf
                                                <x-admin::button variant="secondary" size="sm">Cancel deletion</x-admin::button>
                                            </form>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line px-5 py-3">{{ $requests->links() }}</div>
        @endif
    </x-admin::card>

    <x-admin::card title="Guardian consents" description="Entrants under 18 need a parent or guardian to confirm before paying. Latest 20." :flush="true">
        @if ($guardianConsents->isEmpty())
            <x-admin::empty icon="users" title="No guardian consents yet" />
        @else
            <table>
                <thead><tr><th>Entrant</th><th>Guardian</th><th>Edition</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($guardianConsents as $consent)
                        <tr>
                            <td>{{ $consent->user->name }}<span class="block text-xs text-gray-500">{{ $consent->user->email }}</span></td>
                            <td>{{ $consent->guardian_name }}<span class="block text-xs text-gray-500">{{ $consent->guardian_email }}</span></td>
                            <td class="text-gray-600">{{ $consent->edition->name }}</td>
                            <td>
                                @if ($consent->confirmed_at)
                                    <x-admin::badge tone="green">Confirmed</x-admin::badge>
                                    <span class="block text-xs text-gray-500">{{ $consent->confirmed_at->diffForHumans() }} · {{ $consent->confirmed_ip }}</span>
                                @else
                                    <x-admin::badge tone="amber">Waiting</x-admin::badge>
                                    <span class="block text-xs text-gray-500">asked {{ $consent->requested_at->diffForHumans() }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-admin::card>
@endsection
