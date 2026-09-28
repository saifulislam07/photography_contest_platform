@extends('admin::layouts.app')

@section('title', 'My exports')

@section('content')
    <p class="mb-4 text-sm text-gray-600">Exports are generated in the background — you also get an email when one is ready. Files are deleted after {{ \App\Models\Export::KEEP_DAYS }} days.</p>

    <x-admin::card :flush="true">
        @if ($exports->isEmpty())
            <x-admin::empty icon="upload" title="No exports yet" text="Start one from Reports or Entries." />
        @else
            <table>
                <thead><tr><th>Export</th><th>Format</th><th>Status</th><th class="text-right">Rows</th><th class="text-right">Requested</th><th></th></tr></thead>
                <tbody>
                    @foreach ($exports as $export)
                        <tr>
                            <td>
                                <span class="font-medium">{{ $export->type->label() }}</span>
                                @if ($range = collect([$export->filters['from'] ?? null, $export->filters['to'] ?? null])->filter()->implode(' – '))
                                    <span class="block text-xs text-gray-500">{{ $range }}</span>
                                @endif
                            </td>
                            <td class="uppercase text-gray-600">{{ $export->format }}</td>
                            <td>
                                @if ($export->isReady())
                                    <x-admin::badge tone="green">Ready</x-admin::badge>
                                @elseif ($export->status === 'failed')
                                    <x-admin::badge tone="red" title="{{ $export->error }}">Failed</x-admin::badge>
                                @else
                                    <x-admin::badge tone="blue">Generating…</x-admin::badge>
                                @endif
                            </td>
                            <td class="text-right tabular-nums">{{ $export->rows !== null ? number_format($export->rows) : '—' }}</td>
                            <td class="whitespace-nowrap text-right text-xs text-gray-500">{{ $export->created_at?->diffForHumans() }}</td>
                            <td class="text-right">
                                @if ($export->isReady())
                                    <x-admin::button variant="secondary" size="sm" :href="route('admin.exports.download', $export)">Download</x-admin::button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-admin::card>
@endsection
