@extends('admin::layouts.app')

@section('title', "Results — {$round->name}")

@section('content')
    @include('admin::judging.partials.tabs')

    @php($finalized = $round->status->value === 'finalized')
    @php($selected = array_flip($selection['selected']))
    @php($byRule = array_flip($selection['byRule']))

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('admin.editions.rounds.show', [$edition, $round]) }}" class="text-sm text-gray-500 hover:text-ink">← {{ $round->name }}</a>
            <h2 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold">
                Results <x-admin::badge :tone="$round->status->tone()">{{ $round->status->label() }}</x-admin::badge>
            </h2>
            <p class="mt-1 text-sm text-gray-600">
                {{ $round->method->label() }}
                @if ($round->method->value === 'score') · {{ $round->aggregation->label() }}@if ($round->normalize_scores) · z-score normalised @endif @endif
                · Advance rule: {{ $round->advance_rule->label() }}@if ($round->advance_rule->needsValue()) ({{ rtrim(rtrim(number_format((float) $round->advance_value, 2), '0'), '.') }}{{ $round->advance_rule->value === 'top_percent' ? '%' : '' }})@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-admin::button variant="secondary" icon="upload" :href="route('admin.editions.rounds.results.csv', [$edition, $round])">Export CSV</x-admin::button>
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Entries" :value="number_format(count($ranking))" icon="photo" tone="blue" />
        <x-admin::stat label="Advancing" :value="number_format(count($selection['selected']))" icon="check" tone="green"
            :hint="$selection['limit'] !== null ? 'Cut line at place '.$selection['limit'] : null" />
        <x-admin::stat label="Missing scores" :value="number_format($missing)" icon="warning" :tone="$missing ? 'amber' : 'gray'" />
        <x-admin::stat label="Flagged by judges" :value="number_format(array_sum(array_map(fn ($r) => $r->flags ? 1 : 0, $ranking)))" icon="warning" tone="violet" />
    </div>

    @if ($missing && ! $finalized)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            {{ $missing }} {{ \Illuminate\Support\Str::plural('score', $missing) }} still missing. Advancing needs a reason while scores are missing.
        </div>
    @endif
    @if ($selection['tieAtCut'])
        <div class="mb-4 rounded-xl border border-violet-200 bg-violet-50 px-4 py-3 text-sm text-violet-900">
            Entries are tied at the cut line — all of them are above it. Exclude some by hand if the next round must be smaller.
        </div>
    @endif

    <x-admin::card :flush="true" class="mb-6">
        <div class="overflow-x-auto">
            <table class="text-sm">
                <thead>
                    <tr>
                        @can('entries.moderate')<th class="w-8"><input type="checkbox" data-check-all aria-label="Select all"></th>@endcan
                        <th class="w-12">#</th><th>Entry</th><th>Photographer</th>
                        <th class="text-right">Score</th><th class="text-right">Judges</th>
                        @foreach ($judges as $judge)
                            <th class="text-right" title="{{ $judge->user->name }}">{{ \Illuminate\Support\Str::of($judge->user->name)->explode(' ')->map(fn ($p) => mb_substr($p, 0, 1))->implode('') }}</th>
                        @endforeach
                        <th>Advances</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ranking as $index => $row)
                        @php($entry = $entries[$row->entryId])
                        @php($roundEntry = $roundEntries[$row->entryId])
                        @php($isIn = isset($selected[$row->entryId]))
                        @php($nextRow = $ranking[$index + 1] ?? null)
                        @php($cutAfter = $isIn && $nextRow && ! isset($selected[$nextRow->entryId]))
                        <tr @class(['bg-emerald-50/40' => $isIn, 'bg-violet-50/60' => $row->tieGroup && ! $isIn, 'border-b-2 border-b-accent' => $cutAfter])>
                            @can('entries.moderate')
                                <td><input type="checkbox" name="entry_ids[]" value="{{ $row->entryId }}" form="verify-form" data-check @checked($isIn) aria-label="Select {{ $entry->code }}"></td>
                            @endcan
                            <td class="tabular-nums">
                                {{ $row->rank }}
                                @if ($row->tieGroup)<span class="block text-[10px] font-semibold uppercase text-violet-700">tie {{ $row->tieGroup }}</span>@endif
                            </td>
                            <td>
                                <a href="{{ route('admin.entries.show', $entry) }}" class="flex items-center gap-3">
                                    <span class="size-12 shrink-0 overflow-hidden rounded bg-gray-100">
                                        @if ($thumbs[$entry->id])<img src="{{ $thumbs[$entry->id] }}" alt="" class="size-full object-cover" loading="lazy">@endif
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block font-mono text-xs text-gray-500">{{ $entry->code }}</span>
                                        <span class="block max-w-48 truncate font-medium hover:text-accent">{{ $entry->title ?: 'Untitled' }}</span>
                                        @if ($row->flags)<span class="text-xs text-violet-700">⚑ {{ $row->flags }}</span>@endif
                                        @if ($v = $verifications[$entry->id] ?? null)
                                            <span class="block text-xs"><x-admin::badge :tone="$v->status->tone()">Proof: {{ $v->status->label() }}</x-admin::badge></span>
                                        @endif
                                    </span>
                                </a>
                            </td>
                            <td class="text-gray-600">{{ $entry->user->name }}<span class="block text-xs text-gray-400">{{ $entry->user->country }}</span></td>
                            <td class="text-right font-semibold tabular-nums">{{ $row->score === null ? '—' : rtrim(rtrim(number_format($row->score, 3), '0'), '.') }}</td>
                            <td class="text-right tabular-nums">
                                {{ $row->judges }}
                                @if ($row->missing)<span class="block text-xs text-amber-700">{{ $row->missing }} missing</span>@endif
                            </td>
                            @foreach ($judges as $judge)
                                <td class="text-right tabular-nums text-gray-600">{{ $matrix[$row->entryId][$judge->id] ?? '·' }}</td>
                            @endforeach
                            <td class="whitespace-nowrap">
                                @if ($roundEntry->manual_decision)
                                    <x-admin::badge :tone="$roundEntry->manual_decision === 'include' ? 'green' : 'red'" title="{{ $roundEntry->decision_reason }}">
                                        {{ $roundEntry->manual_decision === 'include' ? 'Included by hand' : 'Excluded by hand' }}
                                    </x-admin::badge>
                                @elseif ($finalized)
                                    @if ($roundEntry->advanced_at)<x-admin::badge tone="green">Advanced</x-admin::badge>@else<span class="text-gray-400">—</span>@endif
                                @else
                                    <span @class(['text-emerald-700 font-medium' => $isIn, 'text-gray-400' => ! $isIn])>{{ $isIn ? 'Yes' : 'No' }}</span>
                                @endif

                                @if (! $finalized)
                                    @can('judging.manage')
                                        <details class="relative mt-1 inline-block">
                                            <summary class="cursor-pointer list-none text-xs text-gray-500 hover:text-ink">Override</summary>
                                            <form method="POST" action="{{ route('admin.editions.rounds.results.decide', [$edition, $round, $row->entryId]) }}"
                                                  class="absolute right-0 z-10 mt-1 w-64 space-y-2 rounded-lg border border-line bg-white p-3 text-left shadow-lg">
                                                @csrf
                                                <select name="decision" class="block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm">
                                                    <option value="include">Include (advance)</option>
                                                    <option value="exclude">Exclude</option>
                                                    @if ($roundEntry->manual_decision)<option value="clear">Remove override</option>@endif
                                                </select>
                                                <textarea name="reason" rows="2" maxlength="500" placeholder="Reason (kept in the log)" class="block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm"></textarea>
                                                <x-admin::button size="sm">Save</x-admin::button>
                                            </form>
                                        </details>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-admin::card>

    @can('entries.moderate')
        <x-admin::card title="Request verification" class="mb-6"
            description="Ask the ticked entries (the advancing ones are ticked) for proof: original / RAW files, releases. Entries already asked are skipped.">
            <form id="verify-form" method="POST" action="{{ route('admin.verification.store') }}" class="grid gap-4 md:grid-cols-2"
                  data-confirm="Email the selected entrants and ask for verification files?">
                @csrf
                <fieldset class="space-y-2">
                    <legend class="mb-1 text-sm font-medium">Ask for</legend>
                    @foreach ($verificationItems as $item)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="items[]" value="{{ $item->value }}" @checked(in_array($item->value, old('items', ['original_file', 'raw_file']), true)) class="rounded text-accent">
                            {{ $item->label() }}
                        </label>
                    @endforeach
                    @error('items')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    @error('entry_ids')<p class="text-sm text-red-600">Tick at least one entry.</p>@enderror
                </fieldset>
                <div class="space-y-3">
                    <x-admin::input type="datetime-local" name="due_at" label="Due ({{ $edition->timezone }})" :value="old('due_at', now($edition->timezone)->addDays(7)->setTime(23, 59)->format('Y-m-d\TH:i'))" required />
                    <x-admin::textarea name="message" label="Message (optional)" rows="3" class="font-sans" maxlength="2000" />
                    <x-admin::button icon="mail">Send requests</x-admin::button>
                </div>
            </form>
        </x-admin::card>
        <script>
            document.querySelector('[data-check-all]')?.addEventListener('change', (e) => {
                document.querySelectorAll('[data-check]').forEach((box) => { box.checked = e.target.checked; });
            });
        </script>
    @endcan

    @if (! $finalized)
        @can('judging.manage')
            <x-admin::card title="Advance" description="Stores the final scores, moves the selected entries on and finalizes this round. This cannot be undone.">
                <form method="POST" action="{{ route('admin.editions.rounds.results.advance', [$edition, $round]) }}" class="space-y-3"
                      data-confirm="Advance {{ count($selection['selected']) }} entries and finalize “{{ $round->name }}”? This cannot be undone.">
                    @csrf
                    @if ($missing)
                        <x-admin::textarea name="override_reason" label="Reason for advancing with missing scores" rows="2" class="font-sans" required maxlength="500" />
                    @endif
                    @error('round')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    <x-admin::button icon="check">Advance {{ count($selection['selected']) }} {{ \Illuminate\Support\Str::plural('entry', count($selection['selected'])) }}</x-admin::button>
                </form>
            </x-admin::card>
        @endcan
    @endif
@endsection
