@extends('admin::layouts.app')

@section('title', 'Ranking — '.$round->title())

@section('content')
    @include('admin::results.partials.tabs')
    @include('admin::voting.partials.round-nav')

    @php($prize = $round->prize)
    @php($canAward = $prize && $round->hasEnded())

    <div class="mb-6 rounded-xl border border-line bg-white px-5 py-4 text-sm text-gray-600 shadow-xs">
        Only confirmed votes that were not voided count — {{ number_format($totals['counted']) }} from {{ number_format($totals['voters']) }} {{ \Illuminate\Support\Str::plural('voter', $totals['voters']) }}.
        @if ($totals['flagged'] > 0)
            <a href="{{ route('admin.editions.voting.review', [$edition, $round]) }}" class="font-medium text-red-700 hover:underline">{{ number_format($totals['flagged']) }} flagged {{ \Illuminate\Support\Str::plural('vote', $totals['flagged']) }}</a> still count until you review them.
        @endif
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @forelse ($ranking as $group)
                <x-admin::card :title="$group['category']['name']" :flush="true">
                    <div class="overflow-x-auto">
                        <table>
                            <thead><tr><th class="w-12">#</th><th class="w-16"></th><th>Entry</th><th class="text-right">Votes</th><th class="text-right">Flagged</th><th class="text-right">Voided</th></tr></thead>
                            <tbody>
                                @foreach ($group['entries'] as $row)
                                    @php($entry = $row['poolEntry']->entry)
                                    <tr @class(['bg-amber-50/60' => $row['rank'] === 1 && $row['votes'] > 0])>
                                        <td class="font-semibold tabular-nums">{{ $row['rank'] }}</td>
                                        <td><x-admin::photo :photo="$photos[$entry->id] ?? null" :caption="$entry->title" class="size-12 rounded" /></td>
                                        <td>
                                            <span class="block font-medium">{{ $entry->title ?: 'Untitled' }}</span>
                                            <span class="text-xs text-gray-500">{{ $entry->code }} · {{ $entry->user->name }}</span>
                                            @if ($award && $award->entry_id === $entry->id)<x-admin::badge tone="red">{{ $award->title() }}</x-admin::badge>@endif
                                        </td>
                                        <td class="text-right text-base font-semibold tabular-nums">{{ number_format($row['votes']) }}</td>
                                        <td class="text-right tabular-nums">
                                            @if ($row['flagged'] > 0)<span class="font-medium text-red-700">{{ number_format($row['flagged']) }}</span>@else<span class="text-gray-400">0</span>@endif
                                        </td>
                                        <td class="text-right tabular-nums text-gray-500">{{ number_format($row['voided']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-admin::card>
            @empty
                <x-admin::card>
                    <x-admin::empty icon="chart" title="No pool yet" text="The ranking appears once the vote has opened." />
                </x-admin::card>
            @endforelse
        </div>

        <div class="space-y-6">
            <x-admin::card title="People's Choice prize">
                @if (! $prize)
                    <p class="text-sm text-gray-600">This vote decides no prize. <a href="{{ route('admin.editions.voting.edit', [$edition, $round]) }}" class="text-accent hover:underline">Choose one</a> to award it from the ranking.</p>
                @else
                    <p class="text-sm font-medium">{{ $prize->title }} <span class="font-normal text-gray-500">— {{ $prize->category ? $prize->category->name.' only' : 'all categories' }}</span></p>
                    @if ($award)
                        <p class="mt-2 text-sm text-gray-600">Given to <span class="font-medium">{{ $award->entry->code }}</span> “{{ $award->entry->title ?: 'Untitled' }}”.</p>
                        @if ($award->getTranslation('citation', (string) array_key_first($locales), false))
                            <p class="mt-1 text-sm text-gray-500 italic">“{{ $award->getTranslation('citation', (string) array_key_first($locales), false) }}”</p>
                        @endif
                    @endif

                    @if (! $round->hasEnded())
                        <p class="mt-3 text-sm text-gray-500">Give the prize once the vote has closed and the flagged votes are reviewed.</p>
                    @elseif ($leaders === [])
                        <p class="mt-3 text-sm text-gray-500">Nobody has a counted vote{{ $prize->category ? ' in this category' : '' }}.</p>
                    @elseif ($canAward)
                        @can('results.manage')
                            @can('voting.manage')
                                <form method="POST" action="{{ route('admin.editions.voting.award', [$edition, $round]) }}" class="mt-4 space-y-3"
                                      data-confirm="Give {{ $prize->title }} to the selected entry?{{ $edition->resultsArePublished() ? ' The results are published: the photographer is emailed at once.' : '' }}">
                                    @csrf
                                    <div>
                                        <label for="entry_id" class="mb-1.5 block text-sm font-medium text-gray-800">{{ count($leaders) > 1 ? 'Tied for first — choose one' : 'Most votes' }}</label>
                                        <select id="entry_id" name="entry_id" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                                            @foreach ($leaders as $row)
                                                <option value="{{ $row['poolEntry']->entry_id }}" @selected($award?->entry_id === $row['poolEntry']->entry_id)>{{ $row['poolEntry']->entry->code }} — {{ $row['poolEntry']->entry->title ?: 'Untitled' }} ({{ number_format($row['votes']) }} votes)</option>
                                            @endforeach
                                        </select>
                                        @error('entry_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                    @foreach ($locales as $locale => $localeName)
                                        <label class="block text-sm">
                                            <span class="mb-1 block font-medium text-gray-700">Citation{{ count($locales) > 1 ? ' — '.$localeName : '' }} <span class="font-normal text-gray-400">(optional)</span></span>
                                            <textarea name="citation[{{ $locale }}]" rows="2" maxlength="2000" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                                placeholder="Empty: “Chosen by the public with N confirmed votes.”">{{ $award?->getTranslation('citation', $locale, false) }}</textarea>
                                        </label>
                                    @endforeach
                                    <x-admin::button size="sm" icon="prizes">{{ $award ? 'Update the prize' : 'Give the prize' }}</x-admin::button>
                                </form>
                            @endcan
                        @endcan
                    @endif
                @endif
            </x-admin::card>

            @if (count($ranking) > 1)
                <x-admin::card title="Top 10 overall" :flush="true">
                    <ol class="divide-y divide-gray-100">
                        @foreach ($overall as $row)
                            <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                                <span class="w-6 font-semibold tabular-nums">{{ $row['rank'] }}</span>
                                <span class="min-w-0 flex-1 truncate">{{ $row['poolEntry']->entry->title ?: 'Untitled' }} <span class="text-xs text-gray-500">{{ $row['poolEntry']->category->name }}</span></span>
                                <span class="font-semibold tabular-nums">{{ number_format($row['votes']) }}</span>
                            </li>
                        @endforeach
                    </ol>
                </x-admin::card>
            @endif
        </div>
    </div>
@endsection
