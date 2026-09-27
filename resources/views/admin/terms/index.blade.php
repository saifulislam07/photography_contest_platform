@extends('admin::layouts.app')

@section('title', 'Terms & policies')

@section('content')
    <p class="mb-6 max-w-3xl text-sm text-gray-600">
        Published versions are permanent — every acceptance points at one. To change a text, create a new version
        (it starts from the current text), then publish it. Tick “requires re-acceptance” for material changes:
        users must then accept it before using their account.
    </p>

    <div class="space-y-6">
        @foreach ($groups as $group)
            <x-admin::card :title="$group['type']->label()">
                <x-slot:actions>
                    @can('cms.create')
                        <a href="{{ route('admin.terms.create', ['type' => $group['type']->value]) }}" class="text-sm text-accent hover:underline">New version</a>
                    @endcan
                </x-slot:actions>

                @if ($group['versions']->isEmpty())
                    <p class="text-sm text-gray-500">No versions yet — the public page shows the CMS page “/{{ $group['type']->value }}”.</p>
                @else
                    <table class="min-w-full text-left text-sm">
                        <thead class="text-xs uppercase text-gray-500">
                            <tr>
                                <th class="py-1 pr-4">Version</th>
                                <th class="py-1 pr-4">Status</th>
                                <th class="py-1 pr-4">Re-acceptance</th>
                                <th class="py-1 pr-4">Accepted by</th>
                                <th class="py-1"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($group['versions'] as $version)
                                <tr>
                                    <td class="py-2 pr-4 font-medium">{{ $version->version }}</td>
                                    <td class="py-2 pr-4">
                                        @if ($version->published_at)
                                            <span class="rounded bg-green-100 px-2 py-0.5 text-xs text-green-800">Published</span>
                                            <x-admin::local-time :at="$version->published_at" class="ml-1 text-xs" />
                                        @else
                                            <span class="rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600">Draft</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-4">{{ $version->requires_reacceptance ? 'Required' : '—' }}</td>
                                    <td class="py-2 pr-4">{{ number_format($version->acceptances_count) }} users</td>
                                    <td class="py-2 text-right">
                                        @if ($version->published_at)
                                            <a href="{{ route('legal.version', [$version->type->value, $version->version]) }}" target="_blank" rel="noopener" class="text-gray-600 hover:underline">View</a>
                                        @else
                                            @can('cms.update')
                                                <a href="{{ route('admin.terms.edit', $version) }}" class="text-accent hover:underline">Edit</a>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-admin::card>
        @endforeach
    </div>
@endsection
