@extends('admin::layouts.app')

@section('title', 'Activity log')

@section('content')
    @php($select = 'rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm')

    <form method="GET" class="mb-4 grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
        <input name="causer" value="{{ request('causer') }}" placeholder="Who (name or email)" class="rounded-lg border border-gray-300 px-3 py-2 text-sm lg:col-span-2" aria-label="Causer">
        <select name="subject" class="{{ $select }}" aria-label="Subject type">
            <option value="">Any subject</option>
            @foreach ($subjectTypes as $type)
                <option value="{{ $type }}" @selected(request('subject') === $type)>{{ class_basename($type) }}</option>
            @endforeach
        </select>
        <select name="log" class="{{ $select }}" aria-label="Log">
            <option value="">Any log</option>
            @foreach ($logs as $log)
                <option value="{{ $log }}" @selected(request('log') === $log)>{{ $log }}</option>
            @endforeach
        </select>
        <select name="event" class="{{ $select }}" aria-label="Event">
            <option value="">Any event</option>
            @foreach ($events as $event)
                <option value="{{ $event }}" @selected(request('event') === $event)>{{ $event }}</option>
            @endforeach
        </select>
        <x-admin::button variant="secondary">Filter</x-admin::button>
        <div class="flex flex-wrap items-center gap-3 lg:col-span-6">
            <label class="flex items-center gap-2 text-sm text-gray-600">From <input type="date" name="from" value="{{ request('from') }}" class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
            <label class="flex items-center gap-2 text-sm text-gray-600">to <input type="date" name="to" value="{{ request('to') }}" class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
            <a href="{{ route('admin.activity.index') }}" class="ml-auto text-sm text-gray-500 hover:text-ink">Reset</a>
        </div>
    </form>

    <x-admin::card :flush="true">
        @if ($activity->isEmpty())
            <x-admin::empty icon="activity" title="Nothing matches" />
        @else
            <div class="overflow-x-auto">
                <table class="table-fixed">
                    <colgroup><col class="w-[38%]"><col class="w-[20%]"><col class="w-[18%]"><col class="w-[10%]"><col class="w-[14%]"></colgroup>
                    <thead><tr><th>What</th><th>Who</th><th>Subject</th><th>Log · event</th><th class="text-right">When</th></tr></thead>
                    <tbody>
                        @foreach ($activity as $item)
                            @php($props = collect($item->properties)->except('impersonator_id'))
                            <tr>
                                <td>
                                    <span class="block">{{ $item->description }}</span>
                                    @if ($props->isNotEmpty())
                                        <details class="mt-1 text-xs text-gray-500">
                                            <summary class="cursor-pointer select-none hover:text-ink">Details</summary>
                                            <pre class="mt-1 max-h-60 overflow-auto rounded-md bg-gray-50 p-2 font-mono text-[11px] whitespace-pre-wrap">{{ json_encode($props, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                        </details>
                                    @endif
                                </td>
                                <td class="truncate">
                                    {{ $item->causer?->name ?? 'System' }}
                                    @if ($item->properties['impersonator_id'] ?? null)
                                        <span class="block text-xs text-amber-700">impersonated by #{{ $item->properties['impersonator_id'] }}</span>
                                    @endif
                                </td>
                                <td class="truncate text-xs text-gray-600">{{ $item->subject_type ? class_basename($item->subject_type).' #'.$item->subject_id : '—' }}</td>
                                <td class="truncate text-xs text-gray-600">{{ $item->log_name }}@if ($item->event) · {{ $item->event }}@endif</td>
                                <td class="whitespace-nowrap text-right text-xs text-gray-500" title="{{ $item->created_at?->utc()->format('Y-m-d H:i:s') }} UTC">{{ $item->created_at?->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line px-5 py-3">{{ $activity->links() }}</div>
        @endif
    </x-admin::card>
@endsection
