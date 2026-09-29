@extends('admin::layouts.app')

@section('title', 'Awards')

@section('content')
    @include('admin::results.partials.tabs')

    <p class="mb-5 max-w-3xl text-sm text-gray-600">
        Give each prize to a finalist and add the jury's citation (shown to the winner and, later, in the public winners gallery).
        Candidates are entries that reached the final stage in the prize's category.
        @if ($edition->settings->allowMultipleAwards) An entry may hold more than one award. @else An entry can hold one award (change this in the edition settings). @endif
    </p>

    @forelse ($groups as $group => $prizes)
        <h3 class="mb-3 mt-8 text-sm font-semibold uppercase tracking-wider text-gray-500 first:mt-0">{{ $group }}</h3>
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($prizes as $prize)
                @php($award = $awards[$prize->id] ?? null)
                <x-admin::card>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold">{{ $prize->title }}</p>
                            <p class="text-xs text-gray-500">Place {{ $prize->rank }}@if ($prize->cash_amount) · {{ $prize->formattedCash() }}@endif</p>
                        </div>
                        @if ($award)
                            <x-admin::badge :tone="$award->level->tone()">{{ $award->level->label() }}</x-admin::badge>
                        @else
                            <x-admin::badge tone="amber">Open</x-admin::badge>
                        @endif
                    </div>

                    @if ($award)
                        <a href="{{ route('admin.entries.show', $award->entry) }}" class="mt-4 flex items-center gap-3 rounded-lg bg-gray-50 p-2 hover:bg-gray-100">
                            <span class="size-14 shrink-0 overflow-hidden rounded bg-gray-200">
                                @if ($thumbs[$award->id])<img src="{{ $thumbs[$award->id] }}" alt="" class="size-full object-cover">@endif
                            </span>
                            <span class="min-w-0 text-sm">
                                <span class="block font-mono text-xs text-gray-500">{{ $award->entry->code }} · {{ $award->entry->category->name }}</span>
                                <span class="block truncate font-medium">{{ $award->entry->title ?: 'Untitled' }}</span>
                                <span class="block text-xs text-gray-500">{{ $award->entry->user->name }} · {{ $award->entry->user->country }}</span>
                            </span>
                        </a>
                    @endif

                    @can('results.manage')
                        @php($options = $candidates($prize))
                        <form method="POST" action="{{ route('admin.editions.results.awards.store', $edition) }}" class="mt-4 space-y-3">
                            @csrf
                            <input type="hidden" name="prize_id" value="{{ $prize->id }}">
                            @if ($published)
                                <input type="hidden" name="entry_id" value="{{ $award?->entry_id }}">
                                <input type="hidden" name="level" value="{{ $award?->level->value }}">
                            @else
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <label class="text-sm sm:col-span-2">
                                        <span class="mb-1 block font-medium text-gray-700">Entry</span>
                                        <select name="entry_id" required class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                            <option value="">Choose a finalist…</option>
                                            @foreach ($options as $candidate)
                                                <option value="{{ $candidate->entry_id }}" @selected($award?->entry_id === $candidate->entry_id)>
                                                    {{ $candidate->rank ? '#'.$candidate->rank.' · ' : '' }}{{ $candidate->entry->code }} — {{ \Illuminate\Support\Str::limit($candidate->entry->title ?: 'Untitled', 32) }} ({{ $candidate->entry->user->name }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="text-sm">
                                        <span class="mb-1 block font-medium text-gray-700">Level</span>
                                        <select name="level" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                            <option value="winner" @selected(! $award || $award->level->value === 'winner')>Winner</option>
                                            <option value="honorable_mention" @selected($award?->level->value === 'honorable_mention' || (! $award && str_contains(strtolower((string) $prize->title), 'mention')))>Honorable mention</option>
                                        </select>
                                    </label>
                                </div>
                                @if ($options->isEmpty())<p class="text-xs text-amber-700">No finalists in this category yet — advance entries through the final round first.</p>@endif
                            @endif

                            @foreach ($locales as $locale => $localeName)
                                <label class="block text-sm">
                                    <span class="mb-1 block font-medium text-gray-700">Jury citation{{ count($locales) > 1 ? ' — '.$localeName : '' }}</span>
                                    <textarea name="citation[{{ $locale }}]" rows="3" maxlength="2000" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                        placeholder="What the jury saw in this photograph…">{{ $award?->getTranslation('citation', $locale, false) }}</textarea>
                                </label>
                            @endforeach

                            <div class="flex items-center gap-2">
                                <x-admin::button size="sm">{{ $award ? 'Save' : 'Award' }}</x-admin::button>
                            </div>
                        </form>
                        @if ($award && ! $published)
                            <form method="POST" action="{{ route('admin.editions.results.awards.destroy', [$edition, $award]) }}" class="mt-2" data-confirm="Take this prize back from {{ $award->entry->code }}?">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">Remove award</button>
                            </form>
                        @endif
                    @else
                        @if ($award?->citation)<p class="mt-3 text-sm italic text-gray-700">“{{ $award->citation }}”</p>@endif
                    @endcan
                </x-admin::card>
            @endforeach
        </div>
    @empty
        <x-admin::card><x-admin::empty icon="prizes" title="No prizes" text="Add prizes to the edition first." /></x-admin::card>
    @endforelse

    @if ($errors->any())
        <div class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
@endsection
