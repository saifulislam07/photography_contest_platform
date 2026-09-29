@extends('admin::layouts.app')

@section('title', 'Sponsors')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">
            Sponsors are kept across editions. Put them into an edition — with a tier and the places they are shown — under
            @if ($current = current_edition())
                <a href="{{ route('admin.editions.sponsors.index', $current->id) }}" class="font-medium text-accent hover:underline">{{ $current->name }} → Sponsors</a>.
            @else
                an edition's Sponsors page.
            @endif
        </p>
        @can('sponsors.create')
            <x-admin::button icon="plus" :href="route('admin.sponsors.create')">New sponsor</x-admin::button>
        @endcan
    </div>

    <x-admin::card :flush="true">
        @if ($sponsors->isEmpty())
            <x-admin::empty icon="prizes" title="No sponsors yet" text="Add the companies that support the contest." />
        @else
            <table class="text-sm">
                <thead><tr><th>Sponsor</th><th>Website</th><th class="text-right">Editions</th><th class="text-right">Impressions (30 days)</th><th class="text-right">Clicks</th><th></th></tr></thead>
                <tbody>
                    @foreach ($sponsors as $sponsor)
                        @php($stats = $last30[$sponsor->id] ?? null)
                        <tr>
                            <td>
                                <a href="{{ route('admin.sponsors.edit', $sponsor) }}" class="flex items-center gap-3 hover:text-accent">
                                    <span class="flex h-10 w-24 shrink-0 items-center justify-center rounded border border-gray-100 bg-white p-1">
                                        @if ($logo = $sponsor->logoUrl())<img src="{{ $logo }}" alt="" class="max-h-8 max-w-full object-contain">@endif
                                    </span>
                                    <span class="font-medium">{{ $sponsor->name }}</span>
                                </a>
                            </td>
                            <td class="max-w-56 truncate text-gray-500">{{ $sponsor->website ? preg_replace('#^https?://#', '', $sponsor->website) : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $sponsor->editions_count }}</td>
                            <td class="text-right tabular-nums">{{ number_format((int) ($stats->impressions ?? 0)) }}</td>
                            <td class="text-right tabular-nums">{{ number_format((int) ($stats->clicks ?? 0)) }}</td>
                            <td class="text-right"><a href="{{ route('admin.sponsors.report', $sponsor) }}" class="text-sm font-medium text-accent hover:underline">Report</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-admin::card>
    <p class="mt-3 text-xs text-gray-500">Counts are anonymous (no visitor data) and move into the reports once a day.</p>
@endsection
