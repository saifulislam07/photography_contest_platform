@extends('admin::layouts.app')

@section('title', 'Entry results')

@section('content')
    @include('admin::results.partials.tabs')

    @php($published = $edition->resultsArePublished())

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <label class="text-sm">
            <span class="mb-1 block font-medium text-gray-700">Stage</span>
            <select name="stage" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                <option value="">All stages</option>
                @foreach (array_reverse(\App\Enums\ResultStage::cases()) as $case)
                    <option value="{{ $case->value }}" @selected($stage === $case)>{{ $case->label() }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">
            <span class="mb-1 block font-medium text-gray-700">Category</span>
            <select name="category" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) request('category') === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
    </form>

    <x-admin::card :flush="true">
        @if ($results->isEmpty())
            <x-admin::empty icon="photo" title="No results yet" text="Results appear once judging rounds advance entries. Use Recompute on the overview after changes." />
        @else
            <div class="overflow-x-auto">
                <table class="text-sm">
                    <thead><tr><th>Entry</th><th>Photographer</th><th>Stage</th><th class="text-right">Rank</th><th class="text-right">Score</th><th>Awards</th>@unless ($published)<th></th>@endunless</tr></thead>
                    <tbody>
                        @foreach ($results as $result)
                            @php($entry = $result->entry)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.entries.show', $entry) }}" class="flex items-center gap-3">
                                        <span class="size-11 shrink-0 overflow-hidden rounded bg-gray-100">
                                            @if ($thumbs[$result->id])<img src="{{ $thumbs[$result->id] }}" alt="" class="size-full object-cover" loading="lazy">@endif
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block font-mono text-xs text-gray-500">{{ $entry->code }} · {{ $entry->category->name }}</span>
                                            <span class="block max-w-52 truncate font-medium hover:text-accent">{{ $entry->title ?: 'Untitled' }}</span>
                                        </span>
                                    </a>
                                </td>
                                <td class="text-gray-600">{{ $entry->user->name }}<span class="block text-xs text-gray-400">{{ $entry->user->country }}</span></td>
                                <td>
                                    <x-admin::badge :tone="$result->stage->tone()">{{ $result->stage->label() }}</x-admin::badge>
                                    @if ($result->isOverridden())
                                        <span class="mt-1 block max-w-48 text-xs text-gray-500" title="{{ $result->override_reason }}">
                                            Set by hand (computed: {{ $result->computed_stage->label() }}) — {{ \Illuminate\Support\Str::limit((string) $result->override_reason, 60) }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-right tabular-nums">{{ $result->rank ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ $result->score === null ? '—' : rtrim(rtrim(number_format($result->score, 3), '0'), '.') }}</td>
                                <td class="text-xs">{{ $entry->awards->map(fn ($a) => $a->prize->title)->implode(', ') ?: '—' }}</td>
                                @unless ($published)
                                    <td class="whitespace-nowrap text-right">
                                        @can('results.manage')
                                            <details class="relative inline-block text-left">
                                                <summary class="cursor-pointer list-none text-xs text-gray-500 hover:text-ink">Override</summary>
                                                <form method="POST" action="{{ route('admin.editions.results.override', [$edition, $result]) }}"
                                                      class="absolute right-0 z-10 mt-1 w-64 space-y-2 rounded-lg border border-line bg-white p-3 shadow-lg">
                                                    @csrf
                                                    <select name="stage" class="block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm">
                                                        @foreach ($overridable as $case)
                                                            <option value="{{ $case->value }}" @selected($result->stage === $case)>{{ $case->label() }}</option>
                                                        @endforeach
                                                        @if ($result->isOverridden())<option value="">Back to computed</option>@endif
                                                    </select>
                                                    <textarea name="reason" rows="2" maxlength="500" placeholder="Reason (kept in the log)" class="block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm"></textarea>
                                                    <x-admin::button size="sm">Save</x-admin::button>
                                                </form>
                                            </details>
                                        @endcan
                                    </td>
                                @endunless
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($results->hasPages())<div class="border-t border-line px-5 py-3">{{ $results->links() }}</div>@endif
        @endif
    </x-admin::card>
    @error('stage')<p class="mt-3 text-sm text-red-600">{{ $message }}</p>@enderror
    @error('reason')<p class="mt-3 text-sm text-red-600">{{ $message }}</p>@enderror
@endsection
