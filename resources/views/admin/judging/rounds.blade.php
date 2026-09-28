@extends('admin::layouts.app')

@section('title', "Judging rounds — {$edition->name}")

@section('header-actions')
    @can('judging.manage')
        <x-admin::button icon="plus" :href="route('admin.editions.rounds.create', $edition)">New round</x-admin::button>
    @endcan
@endsection

@section('content')
    @include('admin::judging.partials.tabs')

    @if ($judgeCount === 0)
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            No active judges yet — <a href="{{ route('admin.editions.judges.index', $edition) }}" class="font-medium underline">invite the jury</a> before generating assignments.
        </div>
    @endif

    @forelse ($groups as $scope => $rounds)
        <x-admin::card :title="$scope" :flush="true" class="mb-6">
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th class="w-12">#</th><th>Round</th><th>Method</th><th>Judges per entry</th><th class="text-right">Entries</th><th class="text-right">Assignments</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($rounds as $round)
                            <tr>
                                <td class="tabular-nums text-gray-500">{{ $round->sequence }}</td>
                                <td>
                                    <a href="{{ route('admin.editions.rounds.show', [$edition, $round]) }}" class="font-medium hover:text-accent">{{ $round->name }}</a>
                                    <span class="block text-xs text-gray-500">{{ $round->stage->label() }}</span>
                                </td>
                                <td class="text-sm text-gray-600">{{ $round->method->label() }}@if ($round->method->usesScale()) ({{ $round->scale_min }}–{{ $round->scale_max }})@endif</td>
                                <td class="text-sm text-gray-600">{{ $round->judges_per_entry ?? 'All judges' }}</td>
                                <td class="text-right tabular-nums">{{ number_format($round->round_entries_count) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($round->assignments_count) }}</td>
                                <td><x-admin::badge :tone="$round->status->tone()">{{ $round->status->label() }}</x-admin::badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin::card>
    @empty
        <x-admin::card>
            <x-admin::empty icon="check" title="No rounds yet" text="Create a first round per category (e.g. screening), then later rounds for the entries that advance." />
        </x-admin::card>
    @endforelse
@endsection
