@extends('admin::layouts.app')

@section('title', "People's Choice — {$edition->name}")

@section('header-actions')
    @can('voting.manage')
        <x-admin::button icon="plus" :href="route('admin.editions.voting.create', $edition)">New public vote</x-admin::button>
    @endcan
@endsection

@section('content')
    @include('admin::results.partials.tabs')

    <div class="mb-6 rounded-xl border border-line bg-white px-5 py-4 text-sm text-gray-600 shadow-xs">
        A public vote shows a pool of entries (the shortlist, the finalists or a hand-picked selection) on the site. Every vote is
        confirmed by email and voters are recognised only by salted hashes. To keep judging blind, a vote opens only once every
        judging round of its entries is finalized.
    </div>

    <x-admin::card :flush="true">
        @if ($rounds->isEmpty())
            <x-admin::empty icon="users" title="No public vote yet" text="Create one for a People's Choice award — usually on the finalists, after judging." />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr><th>Vote</th><th>Pool</th><th>Dates ({{ $edition->timezone }})</th><th>Prize</th><th class="text-right">Counted</th><th class="text-right">To review</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rounds as $round)
                            @php($t = $totals[$round->id])
                            <tr>
                                <td>
                                    <a href="{{ route('admin.editions.voting.show', [$edition, $round]) }}" class="font-medium hover:text-accent">{{ $round->title() }}</a>
                                    <span class="block text-xs text-gray-500">{{ number_format($round->pool_entries_count) }} {{ \Illuminate\Support\Str::plural('entry', $round->pool_entries_count) }} · {{ number_format($t['voters']) }} {{ \Illuminate\Support\Str::plural('voter', $t['voters']) }}</span>
                                </td>
                                <td class="text-sm text-gray-600">{{ $round->pool->label() }}</td>
                                <td class="text-sm whitespace-nowrap text-gray-600">
                                    {{ $round->opens_at ? $edition->toLocal($round->opens_at)->format('j M, H:i') : 'when opened' }}
                                    → {{ $round->closes_at ? $edition->toLocal($round->closes_at)->format('j M Y, H:i') : '—' }}
                                </td>
                                <td class="text-sm text-gray-600">{{ $round->prize?->title ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ number_format($t['counted']) }}</td>
                                <td class="text-right tabular-nums">
                                    @if ($t['flagged'] > 0)
                                        <a href="{{ route('admin.editions.voting.review', [$edition, $round]) }}" class="font-medium text-red-700 hover:underline">{{ number_format($t['flagged']) }}</a>
                                    @else
                                        <span class="text-gray-400">0</span>
                                    @endif
                                </td>
                                <td>
                                    <x-admin::badge :tone="$round->status->tone()">{{ $round->status->label() }}</x-admin::badge>
                                    @if ($round->isAcceptingVotes())<span class="ml-1 inline-block size-2 rounded-full bg-emerald-500 align-middle" title="Taking votes"></span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin::card>
@endsection
