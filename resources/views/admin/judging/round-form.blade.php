@extends('admin::layouts.app')

@section('title', $round->exists ? "Edit {$round->name}" : 'New judging round')

@section('content')
    @include('admin::judging.partials.tabs')

    @php($local = fn ($at) => $at ? $edition->toLocal($at)->format('Y-m-d\TH:i') : null)
    @php($select = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm')

    <form method="POST" action="{{ $round->exists ? route('admin.editions.rounds.update', [$edition, $round]) : route('admin.editions.rounds.store', $edition) }}" class="max-w-4xl space-y-6">
        @csrf
        @if ($round->exists)
            @method('PUT')
        @endif

        <x-admin::card title="Round">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::input name="name" label="Name" :value="$round->name" required maxlength="120" hint="e.g. Street — screening" />
                <div>
                    <label for="category_id" class="mb-1.5 block text-sm font-medium text-gray-800">Category</label>
                    <select id="category_id" name="category_id" class="{{ $select }}" @disabled($round->exists)>
                        <option value="">All categories</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((int) old('category_id', $round->category_id) === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1.5 text-xs text-gray-500">{{ $round->exists ? 'Fixed after creation.' : 'The first round of a category takes its submitted entries; later rounds take the entries advanced from the round before.' }}</p>
                </div>
                <div>
                    <label for="stage" class="mb-1.5 block text-sm font-medium text-gray-800">Stage</label>
                    <select id="stage" name="stage" class="{{ $select }}">
                        @foreach ($stages as $stage)
                            <option value="{{ $stage->value }}" @selected(old('stage', $round->stage?->value) === $stage->value)>{{ $stage->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-admin::input name="judges_per_entry" label="Judges per entry" type="number" min="1" max="50" :value="$round->judges_per_entry"
                    hint="Empty = every judge sees every entry. Otherwise each entry goes to this many judges, spread evenly." />
            </div>
        </x-admin::card>

        <x-admin::card title="Scoring">
            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label for="method" class="mb-1.5 block text-sm font-medium text-gray-800">Method</label>
                    <select id="method" name="method" class="{{ $select }}">
                        @foreach ($methods as $method)
                            <option value="{{ $method->value }}" @selected(old('method', $round->method?->value) === $method->value)>{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-admin::input name="scale_min" label="Scale from" type="number" min="0" max="100" :value="$round->scale_min" hint="Score method only." />
                <x-admin::input name="scale_max" label="Scale to" type="number" min="1" max="100" :value="$round->scale_max" />
                <div class="md:col-span-2">
                    <label for="aggregation" class="mb-1.5 block text-sm font-medium text-gray-800">Combine scores (score method)</label>
                    <select id="aggregation" name="aggregation" class="{{ $select }}">
                        @foreach ($aggregations as $aggregation)
                            <option value="{{ $aggregation->value }}" @selected(old('aggregation', $round->aggregation?->value ?? 'mean') === $aggregation->value)>{{ $aggregation->label() }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1.5 text-xs text-gray-500">Yes/no rounds count yes votes; ranking rounds use a Borda count.</p>
                </div>
                <div class="pt-6">
                    <x-admin::checkbox name="normalize_scores" label="Normalise per judge (z-scores)" :checked="$round->normalize_scores"
                        hint="Evens out strict and generous judges; useful when each entry has only some of the judges." />
                </div>
            </div>
            <div class="mt-5 space-y-3">
                <p class="text-sm font-medium text-gray-800">Judges see</p>
                <x-admin::checkbox name="show_titles" label="Titles" :checked="$round->show_titles" />
                <x-admin::checkbox name="show_captions" label="Image captions" :checked="$round->show_captions" hint="Captions can reveal the photographer — leave off for blind rounds." />
                <x-admin::checkbox name="show_series_statement" label="Series statements" :checked="$round->show_series_statement" />
            </div>
        </x-admin::card>

        <x-admin::card title="Advancement and dates" description="Advancement is applied when the round is finalised (Phase 17). Dates are in the edition's timezone ({{ $edition->timezone }}).">
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="advance_rule" class="mb-1.5 block text-sm font-medium text-gray-800">Who advances</label>
                    <select id="advance_rule" name="advance_rule" class="{{ $select }}">
                        @foreach ($rules as $rule)
                            <option value="{{ $rule->value }}" @selected(old('advance_rule', $round->advance_rule?->value) === $rule->value)>{{ $rule->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-admin::input name="advance_value" label="Value" type="number" step="0.01" min="0" :value="$round->advance_value" hint="N entries, a percentage or a minimum score." />
                <x-admin::input name="opens_at" label="Opens" type="datetime-local" :value="$local($round->opens_at)" />
                <x-admin::input name="closes_at" label="Closes" type="datetime-local" :value="$local($round->closes_at)" hint="Shown to judges as the deadline." />
            </div>
        </x-admin::card>

        <div class="flex gap-3">
            <x-admin::button icon="check">{{ $round->exists ? 'Save round' : 'Create round' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="$round->exists ? route('admin.editions.rounds.show', [$edition, $round]) : route('admin.editions.rounds.index', $edition)">Cancel</x-admin::button>
        </div>
    </form>
@endsection
