@extends('admin::layouts.app')

@section('title', 'Ambassadors')

@section('header-actions')
    @can('marketing.manage')
        <x-admin::button icon="plus" :href="route('admin.ambassadors.create')">New ambassador</x-admin::button>
    @endcan
@endsection

@section('content')
    @include('admin::marketing.partials.tabs')

    <x-admin::card :flush="true">
        @if ($ambassadors->isEmpty())
            <x-admin::empty icon="user" title="No ambassador yet" text="Give a photographer a personal page with their photo and quote, and see who signs up through it." />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th class="w-14"></th><th>Ambassador</th><th>Page</th><th class="text-right">Discount</th><th class="text-right">Sign-ups</th><th class="text-right">Paying</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($ambassadors as $ambassador)
                            <tr>
                                <td>
                                    @if ($ambassador->photoUrl())
                                        <img src="{{ $ambassador->photoUrl() }}" alt="" class="size-10 rounded-full object-cover">
                                    @else
                                        <span class="flex size-10 items-center justify-center rounded-full bg-gray-100 text-sm font-semibold text-gray-500">{{ mb_substr($ambassador->user->name, 0, 1) }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="block font-medium">{{ $ambassador->user->name }}</span>
                                    <span class="text-xs text-gray-500">{{ $ambassador->user->email }}</span>
                                </td>
                                <td class="text-sm"><a href="{{ route('ambassadors.show', $ambassador->code) }}" target="_blank" rel="noopener" class="text-accent hover:underline">/a/{{ $ambassador->code }} ↗</a></td>
                                <td class="text-right tabular-nums">{{ $ambassador->discount_percent ? $ambassador->discount_percent.' %' : '—' }}</td>
                                <td class="text-right tabular-nums">{{ number_format($ambassador->signups_count) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($ambassador->paid_count) }}</td>
                                <td><x-admin::badge :tone="$ambassador->is_active ? 'green' : 'gray'">{{ $ambassador->is_active ? 'Active' : 'Paused' }}</x-admin::badge></td>
                                <td class="text-right">
                                    @can('marketing.manage')
                                        <a href="{{ route('admin.ambassadors.edit', $ambassador) }}" class="text-sm font-medium text-accent hover:underline">Edit</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin::card>
@endsection
