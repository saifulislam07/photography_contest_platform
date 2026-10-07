@extends('admin::layouts.app')

@section('title', $campaign->exists ? 'Edit '.$campaign->name : 'New campaign')

@section('content')
    @include('admin::marketing.partials.tabs')

    @php($options = $campaign->segment_options ?? [])

    <form method="POST" action="{{ $campaign->exists ? route('admin.campaigns.update', $campaign) : route('admin.campaigns.store') }}" class="max-w-4xl space-y-6">
        @csrf
        @if ($campaign->exists)
            @method('PUT')
        @endif

        <x-admin::card title="Message">
            <div class="space-y-4">
                <x-admin::input name="name" label="Internal name" :value="$campaign->name" required maxlength="120" hint="Only staff see this, e.g. “Entries open — subscribers”." />
                <x-admin::input name="subject" label="Subject" :value="$campaign->subject" required maxlength="255" />
                <x-admin::textarea name="body" label="Text (Markdown)" :value="$campaign->body" rows="14"
                    hint="Headings (#), **bold**, lists and links. Buttons: [button url=&quot;…&quot;]Label[/button] · highlighted box: [panel]…[/panel]." />
                <p class="text-xs text-gray-500">
                    Placeholders: @foreach ($variables as $variable)<code class="rounded bg-gray-100 px-1">{{ str_repeat('{', 2).$variable.str_repeat('}', 2) }}</code>@if (! $loop->last), @endif @endforeach.
                    The unsubscribe link is added at the bottom automatically.
                </p>
            </div>
        </x-admin::card>

        <x-admin::card title="Who receives it" description="Marketing opt-outs and the suppression list are always respected — the count after them is shown before you send.">
            <fieldset class="space-y-2">
                @foreach ($segments as $segment)
                    <label class="flex cursor-pointer gap-3 rounded-lg border border-gray-200 p-3 text-sm has-[:checked]:border-accent has-[:checked]:bg-accent/5">
                        <input type="radio" name="segment" value="{{ $segment->value }}" class="mt-0.5 accent-[var(--color-accent)]" @checked(old('segment', $campaign->segment?->value) === $segment->value)>
                        <span><span class="block font-medium">{{ $segment->label() }}</span><span class="text-gray-500">{{ $segment->description() }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            @error('segment')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror

            <div class="mt-5 grid gap-5 md:grid-cols-2">
                <div>
                    <label for="countries" class="mb-1.5 block text-sm font-medium text-gray-800">Countries <span class="font-normal text-gray-400">(for “chosen countries”)</span></label>
                    <select id="countries" name="countries[]" multiple size="8" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                        @foreach ($countries as $code => $countryName)
                            <option value="{{ $code }}" @selected(in_array($code, old('countries', $options['countries'] ?? []), true))>{{ $countryName }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1.5 text-xs text-gray-500">Ctrl / ⌘ + click to pick several.</p>
                    @error('countries')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="categories" class="mb-1.5 block text-sm font-medium text-gray-800">Categories <span class="font-normal text-gray-400">(for “chosen categories”)</span></label>
                    <select id="categories" name="categories[]" multiple size="8" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                        @foreach ($categories as $editionName => $group)
                            <optgroup label="{{ $editionName }}">
                                @foreach ($group as $category)
                                    <option value="{{ $category->id }}" @selected(in_array($category->id, array_map('intval', old('categories', $options['categories'] ?? [])), true))>{{ $category->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('categories')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-admin::card>

        <div class="flex flex-wrap gap-3">
            <x-admin::button icon="check">{{ $campaign->exists ? 'Save' : 'Save draft' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="$campaign->exists ? route('admin.campaigns.show', $campaign) : route('admin.campaigns.index')">Cancel</x-admin::button>
        </div>
    </form>
@endsection
