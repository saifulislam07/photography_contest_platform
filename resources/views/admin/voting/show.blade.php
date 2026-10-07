@extends('admin::layouts.app')

@section('title', $round->title())

@section('content')
    @include('admin::results.partials.tabs')
    @include('admin::voting.partials.round-nav')

    @php($status = $round->status)

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-admin::stat label="Counted votes" :value="number_format($totals['counted'])" icon="check" tone="green" />
        <x-admin::stat label="Voters" :value="number_format($totals['voters'])" icon="users" tone="blue" />
        <x-admin::stat label="Awaiting confirmation" :value="number_format($totals['pending'])" icon="mail" tone="amber" hint="Not counted until confirmed" />
        <x-admin::stat label="Flagged for review" :value="number_format($totals['flagged'])" icon="warning" tone="red" :href="route('admin.editions.voting.review', [$edition, $round])" />
        <x-admin::stat label="Voided" :value="number_format($totals['voided'])" icon="trash" tone="gray" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            {{-- The pool --}}
            @if ($candidates->isNotEmpty() || ($round->pool === \App\Enums\VotingPool::Manual && $round->isEditable()))
                <form method="POST" action="{{ route('admin.editions.voting.pool', [$edition, $round]) }}">
                    @csrf
                    @method('PUT')
                    <x-admin::card title="Pick the entries" :flush="true" description="Judged entries of this edition (past screening). Tick the ones the public can vote for.">
                        @if ($candidates->isEmpty())
                            <x-admin::empty icon="photo" title="Nothing to pick yet" text="Entries appear here once they have advanced past screening." />
                        @else
                            <div class="grid gap-px bg-line sm:grid-cols-2">
                                @foreach ($candidates->groupBy(fn ($e) => $e->category->name) as $categoryName => $entries)
                                    <p class="bg-gray-50 px-4 py-2 text-xs font-semibold tracking-wide text-gray-500 uppercase sm:col-span-2">{{ $categoryName }}</p>
                                    @foreach ($entries as $entry)
                                        <label class="flex cursor-pointer items-center gap-3 bg-white px-4 py-2.5 hover:bg-gray-50 has-[:checked]:bg-accent/5">
                                            <input type="checkbox" name="entries[]" value="{{ $entry->id }}" class="size-4 rounded border-gray-300 accent-[var(--color-accent)]" @checked(in_array($entry->id, $selected, true))>
                                            <x-admin::photo :photo="null" :src="$candidatePhotos[$entry->id]['thumb'] ?? null" class="size-12 shrink-0 rounded" />
                                            <span class="min-w-0 text-sm">
                                                <span class="block truncate font-medium">{{ $entry->title ?: 'Untitled' }}</span>
                                                <span class="block text-xs text-gray-500">{{ $entry->code }} · {{ $entry->result?->stage->label() }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                @endforeach
                            </div>
                        @endif
                        @can('voting.manage')
                            <div class="flex items-center justify-between gap-3 border-t border-line px-5 py-3">
                                <p class="text-sm text-gray-500">{{ count($selected) }} selected</p>
                                <x-admin::button size="sm" icon="check">Save pool</x-admin::button>
                            </div>
                        @endcan
                    </x-admin::card>
                </form>
            @else
                <x-admin::card :title="'Pool — '.number_format($pool->count()).' '.\Illuminate\Support\Str::plural('entry', $pool->count())" :flush="true"
                    :description="$round->isEditable() ? 'Taken from the current results when the vote opens: '.strtolower($round->pool->description()) : 'Fixed when the vote opened.'">
                    @if ($pool->isEmpty())
                        <x-admin::empty icon="photo" title="Filled when the vote opens" text="{{ $round->pool->description() }}" />
                    @else
                        <div class="overflow-x-auto">
                            <table>
                                <thead><tr><th class="w-16"></th><th>Entry</th><th>Category</th><th>Photographer</th><th class="text-right">Votes</th><th>Emailed</th></tr></thead>
                                <tbody>
                                    @foreach ($pool as $poolEntry)
                                        <tr>
                                            <td><x-admin::photo :photo="$photos[$poolEntry->id]" :caption="$poolEntry->entry->title" class="size-12 rounded" /></td>
                                            <td>
                                                <span class="block font-medium">{{ $poolEntry->entry->title ?: 'Untitled' }}</span>
                                                <span class="text-xs text-gray-500">{{ $poolEntry->entry->code }}</span>
                                                @if ($poolEntry->entry->status !== \App\Enums\EntryStatus::Submitted)
                                                    <x-admin::badge tone="red">{{ $poolEntry->entry->status->label() }} — out of the vote</x-admin::badge>
                                                @endif
                                            </td>
                                            <td class="text-sm text-gray-600">{{ $poolEntry->category->name }}</td>
                                            <td class="text-sm text-gray-600">{{ $poolEntry->entry->user->name }}</td>
                                            <td class="text-right tabular-nums">{{ number_format($poolEntry->votes_count) }}</td>
                                            <td class="text-sm text-gray-500">{{ $poolEntry->notified_at ? $edition->toLocal($poolEntry->notified_at)->format('j M') : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-admin::card>
            @endif
        </div>

        <div class="space-y-6">
            {{-- Open / close --}}
            @can('voting.manage')
                <x-admin::card title="Voting">
                    @if ($status === \App\Enums\VotingStatus::Open)
                        <p class="text-sm text-gray-600">
                            @if ($round->opens_at?->isFuture())
                                Scheduled: appears on the site on {{ $edition->toLocal($round->opens_at)->format('j F, H:i') }}.
                            @else
                                Open since {{ $edition->toLocal($round->opens_at)->format('j F, H:i') }}; closes automatically on {{ $edition->toLocal($round->closes_at)->format('j F, H:i') }}.
                            @endif
                        </p>
                        <form method="POST" action="{{ route('admin.editions.voting.close', [$edition, $round]) }}" class="mt-4" data-confirm="Close the vote now? Unconfirmed votes can no longer be confirmed.">
                            @csrf
                            <x-admin::button variant="secondary" size="sm">Close voting now</x-admin::button>
                        </form>
                    @else
                        <p class="text-sm text-gray-600">
                            {{ $status === \App\Enums\VotingStatus::Draft ? 'Opening takes the pool, puts the vote on the site and emails every photographer in the pool their link.' : 'Closed '.($round->closed_at ? $edition->toLocal($round->closed_at)->format('j F, H:i') : '').'. Move the closing date forward (Edit) to reopen it.' }}
                        </p>
                        @if ($blockers !== [])
                            <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
                                <p class="font-medium">Cannot open yet — judging is not finished:</p>
                                <ul class="mt-1 list-disc pl-5">@foreach ($blockers as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>
                            </div>
                        @endif
                        @error('open')
                            <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
                                @foreach ($errors->get('open') as $message)<p>{{ $message }}</p>@endforeach
                            </div>
                        @enderror
                        @if ($status === \App\Enums\VotingStatus::Draft || $round->closes_at?->isFuture())
                            <form method="POST" action="{{ route('admin.editions.voting.open', [$edition, $round]) }}" class="mt-4"
                                  data-confirm="{{ $status === \App\Enums\VotingStatus::Draft ? 'Open the vote? The pool is fixed from now on and the photographers are emailed.' : 'Reopen the vote?' }}">
                                @csrf
                                <x-admin::button size="sm" icon="check" :disabled="$blockers !== []">{{ $status === \App\Enums\VotingStatus::Draft ? 'Open voting' : 'Reopen voting' }}</x-admin::button>
                            </form>
                        @endif
                    @endif
                </x-admin::card>
            @endcan

            {{-- Blind-judging guard --}}
            <x-admin::card title="Judging of these entries" :flush="true" description="Every round must be finalized before the public sees the pool.">
                @if ($judging->isEmpty())
                    <p class="px-5 py-4 text-sm text-gray-500">No judging round covers these entries yet.</p>
                @else
                    <ul class="divide-y divide-gray-100">
                        @foreach ($judging as $judgingRound)
                            @php($done = $judgingRound->status === \App\Enums\RoundStatus::Finalized)
                            <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                                <span @class(['flex size-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold', 'bg-emerald-100 text-emerald-700' => $done, 'bg-red-100 text-red-700' => ! $done])>{{ $done ? '✓' : '✕' }}</span>
                                <span class="min-w-0 flex-1 truncate">{{ $judgingRound->name }}</span>
                                <x-admin::badge :tone="$judgingRound->status->tone()">{{ $judgingRound->status->label() }}</x-admin::badge>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-admin::card>

            <x-admin::card title="Photographers">
                <p class="text-sm text-gray-600">
                    @if ($round->entrants_notified_at)
                        Emailed their voting links on {{ $edition->toLocal($round->entrants_notified_at)->format('j F, H:i') }}.
                    @else
                        Each photographer in the pool gets one email with the link to their entry's voting page when the vote starts.
                    @endif
                </p>
                <p class="mt-2 text-sm text-gray-500">Names on the site: {{ $round->showsPhotographers() ? 'shown (respecting each profile setting)' : 'hidden until the results are published' }}.</p>
            </x-admin::card>
        </div>
    </div>
@endsection
