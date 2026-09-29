@extends('admin::layouts.app')

@section('title', $edition->exists ? "Edit {$edition->name}" : 'New edition')

@section('content')
    <form method="POST" action="{{ $edition->exists ? route('admin.editions.update', $edition) : route('admin.editions.store') }}" class="space-y-6">
        @csrf
        @if ($edition->exists)
            @method('PUT')
        @endif

        <x-admin::card title="Edition">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="md:col-span-2">
                    <x-admin::input name="name" label="Name" :value="$edition->name" required maxlength="255" hint="e.g. International Photo Awards 2027" />
                </div>
                <x-admin::input name="year" label="Year" type="number" :value="$edition->year" required min="2000" max="2100" />
                <x-admin::select
                    name="default_currency"
                    label="Default currency"
                    :value="$edition->default_currency"
                    :options="array_combine(config('contest.currencies'), config('contest.currencies'))"
                />
                <div class="md:col-span-2">
                    <x-admin::input
                        name="timezone"
                        label="Timezone (IANA)"
                        :value="$edition->timezone"
                        list="timezones"
                        required
                        hint="All phase dates are entered and shown in this timezone, e.g. Asia/Dhaka."
                    />
                    <datalist id="timezones">
                        @foreach (\DateTimeZone::listIdentifiers() as $zone)
                            <option value="{{ $zone }}"></option>
                        @endforeach
                    </datalist>
                </div>
            </div>
        </x-admin::card>

        <x-admin::card title="Settings">
            <div class="space-y-4">
                <x-admin::checkbox
                    name="settings[entries_editable_after_submission]"
                    label="Entrants can edit titles and captions after submission (until the edition closes)"
                    :checked="$edition->settings->entriesEditableAfterSubmission"
                    hint="Images can never be replaced after submission."
                />
                <x-admin::checkbox
                    name="settings[allow_currency_switch]"
                    label="Entrants may choose the currency they pay in"
                    :checked="$edition->settings->allowCurrencySwitch"
                    hint="Otherwise entrants from Bangladesh pay in BDT and everyone else in USD."
                />
                <x-admin::input
                    name="settings[minimum_age]"
                    label="Minimum entrant age"
                    type="number"
                    min="0"
                    max="100"
                    :value="$edition->settings->minimumAge"
                    hint="Leave empty for no minimum. When set, entrants must give their date of birth."
                />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin::input name="settings[youth_min_age]" label="Youth categories: youngest age" type="number" min="0" max="25"
                        :value="$edition->settings->youthMinAge" />
                    <x-admin::input name="settings[youth_max_age]" label="Youth categories: oldest age" type="number" min="0" max="25"
                        :value="$edition->settings->youthMaxAge" hint="Age on the day of entering. Entrants under 18 need a guardian's consent." />
                </div>
                <x-admin::checkbox
                    name="settings[show_scores_in_results]"
                    label="Show judges' scores in personal results"
                    :checked="$edition->settings->showScoresInResults"
                />
                <x-admin::checkbox
                    name="settings[participation_certificates]"
                    label="Issue participation certificates"
                    :checked="$edition->settings->participationCertificates"
                />
                <x-admin::checkbox
                    name="settings[allow_multiple_awards]"
                    label="An entry may hold more than one award (e.g. category winner and a sponsor award)"
                    :checked="$edition->settings->allowMultipleAwards"
                />
            </div>
        </x-admin::card>

        <div class="flex gap-3">
            <x-admin::button>{{ $edition->exists ? 'Save changes' : 'Create edition' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="$edition->exists ? route('admin.editions.show', $edition) : route('admin.editions.index')">Cancel</x-admin::button>
        </div>
    </form>
@endsection
