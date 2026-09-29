@extends('admin::layouts.app')

@section('title', $prize->exists ? "Edit prize — {$prize->title}" : "New prize — {$edition->name}")

@section('content')
    @php($locales = config('contest.locales'))

    <form method="POST"
          action="{{ $prize->exists ? route('admin.editions.prizes.update', [$edition, $prize]) : route('admin.editions.prizes.store', $edition) }}"
          class="space-y-6">
        @csrf
        @if ($prize->exists)
            @method('PUT')
        @endif

        <x-admin::card title="Prize">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="md:col-span-2">
                    <x-admin::select
                        name="category_id"
                        label="Category"
                        :value="$prize->category_id"
                        placeholder="Overall / grand prize (no category)"
                        :options="$categories->mapWithKeys(fn ($c) => [$c->id => $c->name])->all()"
                    />
                </div>
                <x-admin::input name="rank" label="Rank" type="number" min="1" max="100" :value="$prize->rank" required hint="1 = first place" />
                <div class="md:col-span-2">
                    <x-admin::select
                        name="sponsor_id"
                        label="Sponsor award"
                        :value="$prize->sponsor_id"
                        placeholder="Not sponsored"
                        :options="\App\Models\Sponsor::query()->orderBy('name')->pluck('name', 'id')->all()"
                        hint="The sponsor's logo is shown with the prize and on the award."
                    />
                </div>
                <x-admin::input name="sort_order" label="Sort order" type="number" min="0" :value="$prize->sort_order" hint="Tie-breaker within the same rank" />
                <x-admin::input
                    name="cash_amount"
                    label="Cash amount"
                    inputmode="decimal"
                    :value="$prize->cash_amount !== null ? number_format($prize->cash_amount / 100, 2, '.', '') : null"
                    hint="Optional, e.g. 1500 or 1500.50"
                />
                <x-admin::select
                    name="currency"
                    label="Currency"
                    :value="$prize->currency ?? $edition->default_currency"
                    :options="array_combine(config('contest.currencies'), config('contest.currencies'))"
                />
            </div>
        </x-admin::card>

        @foreach ($locales as $locale => $localeName)
            <x-admin::card :title="count($locales) > 1 ? 'Content — '.$localeName : 'Content'">
                <div class="space-y-4">
                    <x-admin::input :name="'title['.$locale.']'" label="Title" :value="$prize->getTranslation('title', $locale, false)" maxlength="255" hint="e.g. Photographer of the Year" />
                    <x-admin::textarea :name="'description['.$locale.']'" label="Description (HTML)" rows="4" :value="$prize->getTranslation('description', $locale, false)" />
                </div>
            </x-admin::card>
        @endforeach

        <div class="flex gap-3">
            <x-admin::button>{{ $prize->exists ? 'Save changes' : 'Create prize' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.editions.prizes.index', $edition)">Cancel</x-admin::button>
        </div>
    </form>

    @if ($prize->exists)
        @can('categories.delete')
            <form method="POST" action="{{ route('admin.editions.prizes.destroy', [$edition, $prize]) }}" class="mt-8"
                  data-confirm="Delete this prize?">
                @csrf
                @method('DELETE')
                <x-admin::button variant="danger">Delete prize</x-admin::button>
            </form>
        @endcan
    @endif
@endsection
