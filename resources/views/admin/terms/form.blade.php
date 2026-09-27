@extends('admin::layouts.app')

@section('title', $version->exists ? "{$version->type->label()} — draft {$version->version}" : 'New terms version')

@section('content')
    @php($locales = config('contest.locales'))

    <form method="POST" action="{{ $version->exists ? route('admin.terms.update', $version) : route('admin.terms.store') }}" class="max-w-4xl space-y-6">
        @csrf
        @if ($version->exists)
            @method('PUT')
        @endif

        <x-admin::card title="Version">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::select name="type" label="Document" :value="$version->type?->value"
                    :options="collect(\App\Enums\TermsType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" />
                <x-admin::input name="version" label="Version" :value="$version->version" required maxlength="30" hint="e.g. 2027.1 — letters, numbers, dots and dashes" />
                <div class="md:col-span-2">
                    <x-admin::checkbox name="requires_reacceptance" label="Requires re-acceptance"
                        :checked="$version->requires_reacceptance"
                        hint="For material changes. After publishing, every user must accept this version before using their account." />
                </div>
            </div>
        </x-admin::card>

        @foreach ($locales as $locale => $localeName)
            <x-admin::card :title="count($locales) > 1 ? 'Text — '.$localeName : 'Text'">
                <div class="space-y-4">
                    <x-admin::textarea :name="'summary['.$locale.']'" label="What changed (shown to users)" rows="2" class="font-sans"
                        :value="$version->getTranslation('summary', $locale, false)" maxlength="1000" />
                    <x-admin::rich-editor :name="'body['.$locale.']'" label="Full text" :value="$version->getTranslation('body', $locale, false)" />
                </div>
            </x-admin::card>
        @endforeach

        <div class="flex gap-3">
            <x-admin::button>Save draft</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.terms.index')">Cancel</x-admin::button>
        </div>
    </form>

    @if ($version->exists)
        <div class="mt-8 flex flex-wrap gap-3">
            <form method="POST" action="{{ route('admin.terms.publish', $version) }}"
                  onsubmit="return confirm('Publish now? A published version can never be changed or deleted.')">
                @csrf
                <x-admin::button>Publish</x-admin::button>
            </form>
            @can('cms.delete')
                <form method="POST" action="{{ route('admin.terms.destroy', $version) }}" onsubmit="return confirm('Delete this draft?')">
                    @csrf
                    @method('DELETE')
                    <x-admin::button variant="danger">Delete draft</x-admin::button>
                </form>
            @endcan
        </div>
    @endif
@endsection
