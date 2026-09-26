@extends('admin::layouts.app')

@section('title', $faq->exists ? 'Edit question' : 'New question')

@section('content')
    @php($locales = config('contest.locales'))

    <form method="POST" action="{{ $faq->exists ? route('admin.faqs.update', $faq) : route('admin.faqs.store') }}" class="max-w-3xl space-y-6">
        @csrf
        @if ($faq->exists)
            @method('PUT')
        @endif

        @foreach ($locales as $locale => $localeName)
            <x-admin::card :title="count($locales) > 1 ? 'Question — '.$localeName : 'Question'">
                <div class="space-y-4">
                    <x-admin::input :name="'group['.$locale.']'" label="Group" :value="$faq->getTranslation('group', $locale, false)" maxlength="100" hint="e.g. Entering, Payments, Judging. Questions are grouped by this heading." />
                    <x-admin::input :name="'question['.$locale.']'" label="Question" :value="$faq->getTranslation('question', $locale, false)" maxlength="500" />
                    <x-admin::rich-editor :name="'answer['.$locale.']'" label="Answer" :value="$faq->getTranslation('answer', $locale, false)" />
                </div>
            </x-admin::card>
        @endforeach

        <x-admin::card>
            <x-admin::checkbox name="is_published" label="Published" :checked="$faq->is_published" />
        </x-admin::card>

        <div class="flex gap-3">
            <x-admin::button>{{ $faq->exists ? 'Save' : 'Create' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.faqs.index')">Cancel</x-admin::button>
        </div>
    </form>

    @if ($faq->exists)
        @can('cms.delete')
            <form method="POST" action="{{ route('admin.faqs.destroy', $faq) }}" class="mt-8" onsubmit="return confirm('Delete this question?')">
                @csrf
                @method('DELETE')
                <x-admin::button variant="danger">Delete</x-admin::button>
            </form>
        @endcan
    @endif
@endsection
