@extends('admin::layouts.app')

@section('title', 'Campaigns')

@section('header-actions')
    @can('marketing.manage')
        <x-admin::button icon="plus" :href="route('admin.campaigns.create')">New campaign</x-admin::button>
    @endcan
@endsection

@section('content')
    @include('admin::marketing.partials.tabs')

    <x-admin::card :flush="true">
        @if ($campaigns->isEmpty())
            <x-admin::empty icon="mail" title="No campaign yet" text="Write to your subscribers, last year's entrants or accounts with an unpaid cart." />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th>Campaign</th><th>Segment</th><th>When</th><th class="text-right">Recipients</th><th class="text-right">Sent</th><th class="text-right">Bounced</th><th class="text-right">Unsubscribed</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($campaigns as $campaign)
                            @php($stats = $campaign->stats())
                            <tr>
                                <td>
                                    <a href="{{ route('admin.campaigns.show', $campaign) }}" class="font-medium hover:text-accent">{{ $campaign->name }}</a>
                                    <span class="block max-w-sm truncate text-xs text-gray-500">{{ $campaign->subject }}</span>
                                </td>
                                <td class="text-sm text-gray-600">{{ $campaign->segment->label() }}</td>
                                <td class="text-sm whitespace-nowrap text-gray-600">
                                    @if ($campaign->started_at)<x-admin::local-time :at="$campaign->started_at" />
                                    @elseif ($campaign->scheduled_at)<x-admin::local-time :at="$campaign->scheduled_at" />
                                    @else — @endif
                                </td>
                                <td class="text-right tabular-nums">{{ number_format($stats['recipients']) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($stats['sent']) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($stats['bounced']) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($stats['unsubscribed']) }}</td>
                                <td><x-admin::badge :tone="$campaign->status->tone()">{{ $campaign->status->label() }}</x-admin::badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line p-4">{{ $campaigns->links() }}</div>
        @endif
    </x-admin::card>
@endsection
