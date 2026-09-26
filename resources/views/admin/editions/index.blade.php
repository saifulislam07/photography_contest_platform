@extends('admin::layouts.app')

@section('title', 'Editions')

@section('header-actions')
    @can('editions.create')
        <x-admin::button :href="route('admin.editions.create')">New edition</x-admin::button>
    @endcan
@endsection

@section('content')
    <x-admin::card>
        @if ($editions->isEmpty())
            <p class="text-sm text-gray-600">No editions yet. Create the first one to start the phase engine.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2 pr-4">Year</th>
                            <th class="py-2 pr-4">Name</th>
                            <th class="py-2 pr-4">Phase</th>
                            <th class="py-2 pr-4">Timezone</th>
                            <th class="py-2 pr-4">Currency</th>
                            <th class="py-2 pr-4">Timeline</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($editions as $edition)
                            <tr>
                                <td class="py-3 pr-4 font-medium">{{ $edition->year }}</td>
                                <td class="py-3 pr-4">
                                    <a href="{{ route('admin.editions.show', $edition) }}" class="hover:underline">{{ $edition->name }}</a>
                                    @if ($edition->is_active)
                                        <span class="ml-2 rounded bg-accent px-1.5 py-0.5 text-[10px] font-semibold uppercase text-white">Active</span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4"><x-admin::phase-badge :phase="$edition->current_phase" :forced="$edition->isForced()" /></td>
                                <td class="py-3 pr-4 text-gray-600">{{ $edition->timezone }}</td>
                                <td class="py-3 pr-4 text-gray-600">{{ $edition->default_currency }}</td>
                                <td class="py-3 pr-4 text-gray-600">{{ $edition->phase_windows_count }} phases scheduled</td>
                                <td class="py-3 text-right">
                                    <a href="{{ route('admin.editions.show', $edition) }}" class="text-accent hover:underline">Manage</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin::card>
@endsection
