@extends('admin::layouts.app')

@section('title', 'Press')

@section('content')
    @include('admin::press.partials.tabs')

    @php($filters = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Declined', 'revoked' => 'Revoked', 'all' => 'All'])

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        @foreach ($filters as $key => $filterLabel)
            <a href="{{ route('admin.press.requests.index', ['status' => $key]) }}"
               @class(['rounded-full px-3 py-1 font-medium', 'bg-ink text-white' => $status === $key, 'bg-white text-gray-600 ring-1 ring-line hover:text-ink' => $status !== $key])>
                {{ $filterLabel }}@if ($key !== 'all') <span class="tabular-nums opacity-70">{{ $counts[$key] ?? 0 }}</span>@endif
            </a>
        @endforeach
    </div>

    <x-admin::card :flush="true">
        @if ($requests->isEmpty())
            <x-admin::empty icon="users" title="No requests here" text="Journalists ask for access on the press page." />
        @else
            <div class="divide-y divide-line">
                @foreach ($requests as $press)
                    <div class="grid gap-4 p-4 sm:p-5 lg:grid-cols-[1fr_auto]">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-semibold">{{ $press->name }}</p>
                                <span class="text-gray-400">·</span>
                                <p class="text-gray-700">{{ $press->outlet }}</p>
                                <x-admin::badge :tone="$press->status->tone()">{{ $press->status->label() }}</x-admin::badge>
                            </div>
                            <p class="mt-1 text-sm text-gray-500">
                                <a href="mailto:{{ $press->email }}" class="hover:text-accent">{{ $press->email }}</a>
                                @if ($press->website) · <a href="{{ $press->website }}" target="_blank" rel="noopener noreferrer" class="hover:text-accent">{{ preg_replace('#^https?://#', '', $press->website) }}</a>@endif
                                · asked <x-admin::local-time :at="$press->created_at" />
                            </p>
                            @if ($press->message)
                                <p class="mt-2 max-w-3xl text-sm whitespace-pre-line text-gray-700">{{ $press->message }}</p>
                            @endif
                            @if ($press->decided_at)
                                <p class="mt-2 text-xs text-gray-500">
                                    {{ $press->status->label() }} by {{ $press->decider?->name ?? 'staff' }} · <x-admin::local-time :at="$press->decided_at" />
                                    @if ($press->access_expires_at) · access until <x-admin::local-time :at="$press->access_expires_at" />@endif
                                    @if ($press->downloads_count) · {{ $press->downloads_count }} {{ \Illuminate\Support\Str::plural('download', $press->downloads_count) }}@endif
                                    @if ($press->decision_note) · “{{ $press->decision_note }}”@endif
                                </p>
                            @endif
                        </div>

                        @can('press.manage')
                            <div class="flex flex-wrap items-start gap-2 lg:justify-end">
                                @if ($press->status !== \App\Enums\PressRequestStatus::Approved || ! $press->hasAccess())
                                    <form method="POST" action="{{ route('admin.press.requests.decide', $press) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="approved">
                                        <x-admin::button size="sm" icon="check">{{ $press->status === \App\Enums\PressRequestStatus::Pending ? 'Approve' : 'Give access again' }}</x-admin::button>
                                    </form>
                                @endif
                                @if ($press->status === \App\Enums\PressRequestStatus::Pending)
                                    <form method="POST" action="{{ route('admin.press.requests.decide', $press) }}" class="flex gap-2">
                                        @csrf
                                        <input type="hidden" name="decision" value="rejected">
                                        <input type="text" name="note" maxlength="500" placeholder="Reason (emailed)" aria-label="Reason for declining" class="w-48 rounded-lg border border-gray-300 px-3 py-1.5 text-sm">
                                        <x-admin::button size="sm" variant="secondary">Decline</x-admin::button>
                                    </form>
                                @endif
                                @if ($press->status === \App\Enums\PressRequestStatus::Approved)
                                    <form method="POST" action="{{ route('admin.press.requests.decide', $press) }}" data-confirm="Revoke {{ $press->name }}’s access? Their links stop working at once.">
                                        @csrf
                                        <input type="hidden" name="decision" value="revoked">
                                        <x-admin::button size="sm" variant="secondary">Revoke</x-admin::button>
                                    </form>
                                @endif
                            </div>
                        @endcan
                    </div>
                @endforeach
            </div>
            <div class="border-t border-line p-4">{{ $requests->links() }}</div>
        @endif
    </x-admin::card>
@endsection
