@extends('admin::layouts.app')

@section('title', $page->exists ? "Edit page — {$page->title}" : 'New page')

@section('header-actions')
    @if ($page->exists)
        <x-admin::button variant="secondary" :href="$page->url()" target="_blank" rel="noopener">{{ $page->is_published ? 'View' : 'Preview' }}</x-admin::button>
    @endif
@endsection

@section('content')
    @php($locales = config('contest.locales'))

    <form method="POST" enctype="multipart/form-data"
          action="{{ $page->exists ? route('admin.pages.update', $page) : route('admin.pages.store') }}"
          class="max-w-4xl space-y-6">
        @csrf
        @if ($page->exists)
            @method('PUT')
        @endif

        @foreach ($locales as $locale => $localeName)
            <x-admin::card :title="count($locales) > 1 ? 'Content — '.$localeName : 'Content'">
                <div class="space-y-4">
                    <x-admin::input :name="'title['.$locale.']'" label="Title" :value="$page->getTranslation('title', $locale, false)" maxlength="255" />
                    <x-admin::rich-editor :name="'body['.$locale.']'" label="Body" :value="$page->getTranslation('body', $locale, false)" />
                    <div class="grid gap-4 md:grid-cols-2">
                        <x-admin::input :name="'meta_title['.$locale.']'" label="SEO title" :value="$page->getTranslation('meta_title', $locale, false)" maxlength="70" hint="Optional, up to 70 characters. Defaults to the title." />
                        <x-admin::input :name="'meta_description['.$locale.']'" label="SEO description" :value="$page->getTranslation('meta_description', $locale, false)" maxlength="300" hint="Optional, 120–160 characters works best." />
                    </div>
                </div>
            </x-admin::card>
        @endforeach

        <x-admin::card title="Publishing">
            <div class="grid gap-4 md:grid-cols-3">
                <x-admin::input name="slug" label="Address (slug)" :value="$page->slug" hint="{{ url('/') }}/…  Leave empty to generate from the title." />
                <x-admin::select name="template" label="Template" :value="$page->template?->value"
                    :options="collect(\App\Enums\PageTemplate::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" />
                <x-admin::input name="sort_order" label="Footer order" type="number" min="0" :value="$page->sort_order" />
            </div>
            <div class="mt-4 space-y-3">
                <x-admin::checkbox name="is_published" label="Published" :checked="$page->is_published" hint="Drafts can be previewed by CMS staff only." />
                <x-admin::checkbox name="show_in_footer" label="Show in the footer" :checked="$page->show_in_footer" />
            </div>
        </x-admin::card>

        <x-admin::card title="Share image">
            @if ($url = $page->ogImageUrl())
                <div class="mb-4 flex items-center gap-4">
                    <img src="{{ $url }}" alt="" class="h-20 w-36 rounded object-cover">
                    <x-admin::checkbox name="remove_og_image" label="Remove image" />
                </div>
            @endif
            <x-admin::input name="og_image" label="Upload" type="file" accept="image/jpeg,image/png" hint="Optional. 1200 × 630 px. Falls back to the default share image." />
        </x-admin::card>

        <div class="flex gap-3">
            <x-admin::button>{{ $page->exists ? 'Save page' : 'Create page' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.pages.index')">Cancel</x-admin::button>
        </div>
    </form>

    @if ($page->exists)
        @can('cms.delete')
            <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" class="mt-8" onsubmit="return confirm('Delete this page?')">
                @csrf
                @method('DELETE')
                <x-admin::button variant="danger">Delete page</x-admin::button>
            </form>
        @endcan
    @endif
@endsection
