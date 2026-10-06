@extends('admin::layouts.app')

@section('title', $post->exists ? "Edit post — {$post->title}" : 'New post')

@section('header-actions')
    @if ($post->exists && $post->isPublished())
        <x-admin::button variant="secondary" :href="route('blog.show', $post->slug)" target="_blank" rel="noopener">View</x-admin::button>
    @endif
@endsection

@section('content')
    @php($locales = config('contest.locales'))

    <form method="POST" enctype="multipart/form-data"
          action="{{ $post->exists ? route('admin.posts.update', $post) : route('admin.posts.store') }}"
          class="max-w-4xl space-y-6">
        @csrf
        @if ($post->exists)
            @method('PUT')
        @endif

        @foreach ($locales as $locale => $localeName)
            <x-admin::card :title="count($locales) > 1 ? 'Content — '.$localeName : 'Content'">
                <div class="space-y-4">
                    <x-admin::input :name="'title['.$locale.']'" label="Title" :value="$post->getTranslation('title', $locale, false)" maxlength="255" />
                    <x-admin::textarea :name="'excerpt['.$locale.']'" label="Excerpt" rows="2" class="font-sans" :value="$post->getTranslation('excerpt', $locale, false)" maxlength="500" hint="Plain text shown in lists and as the default description." />
                    <x-admin::rich-editor :name="'body['.$locale.']'" label="Body" :value="$post->getTranslation('body', $locale, false)" />
                    <div class="grid gap-4 md:grid-cols-2">
                        <x-admin::input :name="'meta_title['.$locale.']'" label="SEO title" :value="$post->getTranslation('meta_title', $locale, false)" maxlength="70" />
                        <x-admin::input :name="'meta_description['.$locale.']'" label="SEO description" :value="$post->getTranslation('meta_description', $locale, false)" maxlength="300" />
                    </div>
                </div>
            </x-admin::card>
        @endforeach

        <x-admin::card title="Publishing">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::input name="slug" label="Address (slug)" :value="$post->slug" hint="/blog/…  Leave empty to generate from the title." />
                <x-admin::input name="published_at" label="Publish at (UTC)" type="datetime-local"
                    :value="$post->published_at?->utc()->format('Y-m-d\TH:i')"
                    hint="Empty = draft. A future time schedules the post." />
                <div class="md:col-span-2">
                    <x-admin::input name="tags" label="Tags" :value="implode(', ', $post->tags ?? [])" maxlength="300"
                        hint="Comma-separated. Tag a post “press” to list it as a press release on the press page." />
                </div>
            </div>
        </x-admin::card>

        <x-admin::card title="Cover image">
            @if ($cover = $post->getFirstMedia(\App\Models\Post::COVER))
                <div class="mb-4 flex items-center gap-4">
                    <img src="{{ $cover->getUrl() }}" alt="" class="h-20 w-36 rounded object-cover">
                    <x-admin::checkbox name="remove_cover" label="Remove cover" />
                </div>
            @endif
            <x-admin::input name="cover" label="Upload" type="file" accept="image/jpeg,image/png,image/webp" hint="JPEG, PNG or WebP up to 10 MB. Also used as the share image." />
        </x-admin::card>

        <div class="flex gap-3">
            <x-admin::button>{{ $post->exists ? 'Save post' : 'Create post' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.posts.index')">Cancel</x-admin::button>
        </div>
    </form>

    @if ($post->exists)
        @can('cms.delete')
            <form method="POST" action="{{ route('admin.posts.destroy', $post) }}" class="mt-8" data-confirm="Delete this post?">
                @csrf
                @method('DELETE')
                <x-admin::button variant="danger">Delete post</x-admin::button>
            </form>
        @endcan
    @endif
@endsection
