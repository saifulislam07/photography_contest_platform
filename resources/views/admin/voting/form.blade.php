@extends('admin::layouts.app')

@section('title', $round->exists ? 'Edit '.$round->title() : 'New public vote')

@section('content')
    @include('admin::results.partials.tabs')

    @php($local = fn ($at) => $at ? $edition->toLocal($at)->format('Y-m-d\TH:i') : null)
    @php($select = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm')

    <form method="POST" action="{{ $round->exists ? route('admin.editions.voting.update', [$edition, $round]) : route('admin.editions.voting.store', $edition) }}" class="max-w-4xl space-y-6">
        @csrf
        @if ($round->exists)
            @method('PUT')
        @endif

        @if ($live)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                This vote has opened: its pool, opening date and votes per voter are fixed. You can still change the texts, the closing date, what the public sees and the prize.
            </div>
        @endif

        <x-admin::card title="The vote">
            <div class="space-y-4">
                @foreach ($locales as $locale => $localeName)
                    <x-admin::input :name="'name['.$locale.']'" :label="'Name'.(count($locales) > 1 ? ' — '.$localeName : '')" :value="$round->getTranslation('name', $locale, false)"
                        maxlength="120" :required="$locale === config('app.fallback_locale')" hint="Shown on the site, e.g. “People's Choice 2027”." />
                @endforeach
                @foreach ($locales as $locale => $localeName)
                    <x-admin::textarea :name="'description['.$locale.']'" :label="'Introduction'.(count($locales) > 1 ? ' — '.$localeName : '')" rows="3"
                        :value="$round->getTranslation('description', $locale, false)" hint="A sentence or two above the photographs (optional)." />
                @endforeach
            </div>
        </x-admin::card>

        <x-admin::card title="Pool" description="Which entries the public can vote for. A vote can only open once every judging round of these entries is finalized.">
            <fieldset class="grid gap-3 md:grid-cols-3" @disabled($live)>
                @foreach ($pools as $pool)
                    <label class="flex cursor-pointer gap-3 rounded-lg border border-gray-200 p-3 text-sm has-[:checked]:border-accent has-[:checked]:bg-accent/5">
                        <input type="radio" name="pool" value="{{ $pool->value }}" class="mt-0.5 accent-[var(--color-accent)]" @checked(old('pool', $round->pool?->value) === $pool->value)>
                        <span><span class="block font-medium">{{ $pool->label() }}</span><span class="text-gray-500">{{ $pool->description() }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            @if ($live)<input type="hidden" name="pool" value="{{ $round->pool->value }}">@endif
            @error('pool')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
        </x-admin::card>

        <x-admin::card title="Dates and voting rules" description="Dates are in the edition's timezone ({{ $edition->timezone }}).">
            <div class="grid gap-4 md:grid-cols-3">
                <x-admin::input name="opens_at" label="Opens" type="datetime-local" :value="$local($round->opens_at)" :readonly="$live" hint="Empty = when you open it." />
                <x-admin::input name="closes_at" label="Closes" type="datetime-local" :value="$local($round->closes_at)" required />
                <x-admin::input name="votes_per_voter" label="Votes per voter and category" type="number" min="1" max="10" :value="$round->votes_per_voter ?? 1" :readonly="$live"
                    hint="Each email address can vote for this many different entries per category." />
            </div>
            <div class="mt-5 space-y-3">
                <x-admin::checkbox name="show_live_counts" label="Show vote counts on the site while voting is open" :checked="$round->show_live_counts"
                    hint="Off by default: visible counts invite bandwagon voting and make manipulation easier to aim." />
                <x-admin::checkbox name="show_photographers" label="Name the photographers before the results are published" :checked="$round->show_photographers"
                    hint="Off by default. Names always respect each photographer's public-display setting." />
            </div>
        </x-admin::card>

        <x-admin::card title="People's Choice prize" description="The prize this vote decides. It is given from the ranking once the vote closes, and the jury cannot assign it.">
            <div class="max-w-md">
                <label for="prize_id" class="mb-1.5 block text-sm font-medium text-gray-800">Prize</label>
                <select id="prize_id" name="prize_id" class="{{ $select }}">
                    <option value="">No prize (vote for fun)</option>
                    @foreach ($prizes as $prize)
                        <option value="{{ $prize->id }}" @selected((int) old('prize_id', $round->prize_id) === $prize->id)>{{ $prize->title }} — {{ $prize->category ? $prize->category->name : 'overall' }}</option>
                    @endforeach
                </select>
                @error('prize_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                <p class="mt-1.5 text-xs text-gray-500">Create a “People's Choice” prize under Prizes first. A category prize ranks only that category's entries.</p>
            </div>
        </x-admin::card>

        <div class="flex flex-wrap gap-3">
            <x-admin::button icon="check">{{ $round->exists ? 'Save' : 'Create vote' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="$round->exists ? route('admin.editions.voting.show', [$edition, $round]) : route('admin.editions.voting.index', $edition)">Cancel</x-admin::button>
        </div>
    </form>

    @if ($round->exists && $round->isEditable())
        <form method="POST" action="{{ route('admin.editions.voting.destroy', [$edition, $round]) }}" class="mt-10 max-w-4xl" data-confirm="Delete this draft vote?">
            @csrf
            @method('DELETE')
            <x-admin::button variant="secondary" size="sm" icon="trash">Delete draft</x-admin::button>
        </form>
    @endif
@endsection
