@extends('admin::layouts.app')

@section('title', 'Verify '.$verification->entry->code)

@section('content')
    @php($entry = $verification->entry)
    @php($format = fn ($value) => is_bool($value) ? ($value ? 'Yes' : 'No') : (string) ($value ?? ''))

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('admin.verification.index') }}" class="text-sm text-gray-500 hover:text-ink">← Verification</a>
            <h2 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold">
                <a href="{{ route('admin.entries.show', $entry) }}" class="font-mono hover:text-accent">{{ $entry->code }}</a>
                <x-admin::badge :tone="$verification->status->tone()">{{ $verification->status->label() }}</x-admin::badge>
            </h2>
            <p class="mt-1 text-sm text-gray-600">{{ $entry->title ?: 'Untitled' }} · {{ $entry->category->name }} · {{ $entry->user->name }} ({{ $entry->user->email }})</p>
            <p class="mt-1 text-sm text-gray-500">Asked for: {{ implode(', ', $verification->itemLabels()) }} · due {{ $verification->due_at->diffForHumans() }}</p>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::card title="Entered image" :flush="true">
                    <div class="flex h-80 items-center justify-center bg-gray-900">
                        @if ($entryPhoto)<x-admin::photo :photo="$entryPhoto" :src="$entryPhoto['preview']" :caption="'Entered: '.$entry->code" class="w-full cursor-zoom-in bg-gray-900" img-class="mx-auto max-h-80 w-full object-contain" />@endif
                    </div>
                </x-admin::card>
                <x-admin::card title="Files sent" :flush="true">
                    @forelse ($files as $file)
                        <div class="flex items-center gap-3 border-b border-gray-100 px-4 py-3 last:border-0">
                            <x-admin::photo :photo="$file['photo']" :caption="$file['upload']->original_name" class="size-14 shrink-0 rounded" />
                            <span class="min-w-0 flex-1 text-sm">
                                <span class="block truncate font-medium">{{ $file['upload']->original_name }}</span>
                                <span class="block text-xs text-gray-500">
                                    {{ number_format($file['upload']->declared_size / 1048576, 1) }} MB · {{ $file['meta']['real_mime'] ?? $file['upload']->declared_mime }}
                                    @if ($file['upload']->width) · {{ $file['upload']->width }} × {{ $file['upload']->height }} px @endif
                                    · {{ $file['upload']->status->value }}
                                </span>
                            </span>
                            @if ($file['upload']->status->value === 'ready')
                                <a href="{{ route('admin.verification.download', [$verification, $file['upload']]) }}" class="text-sm font-medium text-accent hover:underline">Download</a>
                            @endif
                        </div>
                    @empty
                        <p class="px-4 py-6 text-sm text-gray-500">Nothing received yet.</p>
                    @endforelse
                </x-admin::card>
            </div>

            <x-admin::card title="EXIF comparison" :flush="true" description="The entered image next to each file that carries metadata. Differences are highlighted.">
                <div class="overflow-x-auto">
                    <table class="text-sm">
                        <thead>
                            <tr>
                                <th>Field</th><th>Entered image</th>
                                @foreach ($files as $i => $file)
                                    <th class="max-w-40 truncate" title="{{ $file['upload']->original_name }}">File {{ $i + 1 }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-gray-500">Size</td>
                                <td>{{ $entryUpload?->width ? $entryUpload->width.' × '.$entryUpload->height : '—' }}</td>
                                @foreach ($files as $file)
                                    <td>{{ $file['upload']->width ? $file['upload']->width.' × '.$file['upload']->height : '—' }}</td>
                                @endforeach
                            </tr>
                            @foreach ($compared as $key => $label)
                                @php($mine = $format($entryMeta[$key] ?? null))
                                <tr>
                                    <td class="text-gray-500">{{ $label }}</td>
                                    <td>{{ $mine !== '' ? $mine : '—' }}</td>
                                    @foreach ($files as $file)
                                        @php($theirs = $format($file['meta'][$key] ?? null))
                                        <td @class(['bg-amber-50 font-medium text-amber-900' => $theirs !== '' && $mine !== '' && $theirs !== $mine])>{{ $theirs !== '' ? $theirs : '—' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin::card>
        </div>

        <div class="space-y-6">
            @if ($verification->message)
                <x-admin::card title="Our message"><p class="whitespace-pre-line text-sm text-gray-700">{{ $verification->message }}</p></x-admin::card>
            @endif
            @if ($verification->user_notes)
                <x-admin::card title="Entrant's notes"><p class="whitespace-pre-line text-sm text-gray-700">{{ $verification->user_notes }}</p></x-admin::card>
            @endif

            @if ($verification->status->isOpen())
                @can('entries.moderate')
                    <x-admin::card title="Decision">
                        <form method="POST" action="{{ route('admin.verification.decide', $verification) }}" class="space-y-3"
                              data-confirm="Record this decision? A failed verification disqualifies the entry and emails the entrant.">
                            @csrf
                            <label class="flex items-center gap-2 text-sm"><input type="radio" name="decision" value="verified" checked class="text-accent"> Verified — the entry stands</label>
                            <label class="flex items-center gap-2 text-sm"><input type="radio" name="decision" value="failed" class="text-accent"> Failed — disqualify the entry</label>
                            <x-admin::textarea name="reason" label="Reason / notes (sent to the entrant when failed)" rows="3" class="font-sans" maxlength="500" />
                            <x-admin::button>Save decision</x-admin::button>
                        </form>
                    </x-admin::card>
                @endcan
            @else
                <x-admin::card title="Decision">
                    <p class="text-sm">{{ $verification->status->label() }} by {{ $verification->decider?->name ?? 'staff' }} {{ $verification->decided_at?->diffForHumans() }}</p>
                    @if ($verification->admin_notes)<p class="mt-2 rounded-md bg-gray-50 p-3 text-sm text-gray-700">{{ $verification->admin_notes }}</p>@endif
                </x-admin::card>
            @endif
        </div>
    </div>
@endsection
