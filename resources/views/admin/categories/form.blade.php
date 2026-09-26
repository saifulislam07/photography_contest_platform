@extends('admin::layouts.app')

@section('title', $category->exists ? "Edit {$category->name}" : "New category — {$edition->name}")

@section('content')
    @php($locales = config('contest.locales'))
    @php($selectedMimes = old('allowed_mimes', $category->allowed_mimes ?? []))

    <form method="POST" enctype="multipart/form-data"
          action="{{ $category->exists ? route('admin.editions.categories.update', [$edition, $category]) : route('admin.editions.categories.store', $edition) }}"
          class="max-w-4xl space-y-6">
        @csrf
        @if ($category->exists)
            @method('PUT')
        @endif

        @foreach ($locales as $locale => $localeName)
            <x-admin::card :title="count($locales) > 1 ? 'Content — '.$localeName : 'Content'">
                <div class="space-y-4">
                    <x-admin::input :name="'name['.$locale.']'" label="Name" :value="$category->getTranslation('name', $locale, false)" maxlength="255" />
                    <x-admin::textarea
                        :name="'description['.$locale.']'"
                        label="Description (HTML)"
                        :value="$category->getTranslation('description', $locale, false)"
                        hint="Allowed: paragraphs, headings, bold/italic, lists, links. Anything else is removed on save."
                    />
                    <x-admin::textarea
                        :name="'rules['.$locale.']'"
                        label="Rules (HTML)"
                        rows="10"
                        :value="$category->getTranslation('rules', $locale, false)"
                    />
                </div>
            </x-admin::card>
        @endforeach

        <x-admin::card title="Entry format">
            <div class="grid gap-4 md:grid-cols-3">
                <x-admin::select
                    name="type"
                    label="Type"
                    :value="$category->type?->value"
                    :options="collect(\App\Enums\CategoryType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()"
                />
                <x-admin::input name="series_min_images" label="Series: min images" type="number" min="2" max="20" :value="$category->series_min_images" hint="Series only" />
                <x-admin::input name="series_max_images" label="Series: max images" type="number" min="2" max="20" :value="$category->series_max_images" hint="Series only" />
                <x-admin::input name="max_entries_per_user" label="Max entries per person" type="number" min="1" max="100" :value="$category->max_entries_per_user" required />
                <x-admin::select
                    name="color_mode"
                    label="Colour"
                    :value="$category->color_mode?->value"
                    :options="collect(\App\Enums\ColorMode::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all()"
                />
            </div>
        </x-admin::card>

        <x-admin::card title="File requirements">
            <div class="grid gap-4 md:grid-cols-3">
                <fieldset class="md:col-span-3">
                    <legend class="mb-1 text-sm font-medium text-gray-700">Accepted file types</legend>
                    <div class="flex flex-wrap gap-4">
                        @foreach (config('contest.upload_mimes') as $mime => $mimeLabel)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="allowed_mimes[]" value="{{ $mime }}" class="rounded border-gray-300" @checked(in_array($mime, $selectedMimes, true))>
                                {{ $mimeLabel }}
                            </label>
                        @endforeach
                    </div>
                    @error('allowed_mimes') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </fieldset>
                <x-admin::input name="min_long_edge_px" label="Min long edge (px)" type="number" min="200" :value="$category->min_long_edge_px" required />
                <x-admin::input name="max_long_edge_px" label="Max long edge (px)" type="number" :value="$category->max_long_edge_px" hint="Optional" />
                <x-admin::input name="max_file_mb" label="Max file size (MB)" type="number" min="1" max="200" :value="$category->max_file_mb" required />
            </div>
        </x-admin::card>

        <x-admin::card title="Options">
            <div class="space-y-3">
                <x-admin::checkbox name="allows_ai_assisted" label="Allow AI-assisted entries (must be declared by the entrant)" :checked="$category->allows_ai_assisted" />
                <x-admin::checkbox name="is_youth" label="Youth category (age limits apply)" :checked="$category->is_youth" />
                <x-admin::checkbox name="is_active" label="Visible and open for entries" :checked="$category->is_active" />
            </div>
        </x-admin::card>

        <x-admin::card title="Cover image">
            @if ($cover = $category->getFirstMedia(\App\Models\Category::COVER))
                <div class="mb-4 flex items-center gap-4">
                    <img src="{{ $cover->getUrl() }}" alt="" class="h-24 w-32 rounded object-cover">
                    <x-admin::checkbox name="remove_cover" label="Remove cover image" />
                </div>
            @endif
            <x-admin::input name="cover" label="Upload cover" type="file" accept="image/jpeg,image/png,image/webp" hint="JPEG, PNG or WebP, up to 10 MB." />
        </x-admin::card>

        <div class="flex flex-wrap gap-3">
            <x-admin::button>{{ $category->exists ? 'Save changes' : 'Create category' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.editions.categories.index', $edition)">Cancel</x-admin::button>
        </div>
    </form>

    @if ($category->exists)
        @can('categories.delete')
            <form method="POST" action="{{ route('admin.editions.categories.destroy', [$edition, $category]) }}" class="mt-8"
                  onsubmit="return confirm('Delete this category and all of its prizes?')">
                @csrf
                @method('DELETE')
                <x-admin::button variant="danger">Delete category</x-admin::button>
            </form>
        @endcan
    @endif
@endsection
