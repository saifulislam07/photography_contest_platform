@extends('admin::layouts.app')

@section('title', $member->exists ? "Edit {$member->name}" : "Add jury member — {$edition->name}")

@section('content')
    @php($locales = config('contest.locales'))

    <form method="POST" enctype="multipart/form-data"
          action="{{ $member->exists ? route('admin.editions.jury.update', [$edition, $member]) : route('admin.editions.jury.store', $edition) }}"
          class="max-w-3xl space-y-6">
        @csrf
        @if ($member->exists)
            @method('PUT')
        @endif

        <x-admin::card title="Profile">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::input name="name" label="Name" :value="$member->name" required maxlength="255" />
                <x-admin::select name="country" label="Country" :value="$member->country" placeholder="—" :options="config('countries')" />
                <div class="md:col-span-2">
                    <x-admin::input name="website" label="Website" type="url" placeholder="https://" :value="$member->website" />
                </div>
            </div>
        </x-admin::card>

        @foreach ($locales as $locale => $localeName)
            <x-admin::card :title="count($locales) > 1 ? 'Text — '.$localeName : 'Text'">
                <div class="space-y-4">
                    <x-admin::input :name="'title['.$locale.']'" label="Title" :value="$member->getTranslation('title', $locale, false)" maxlength="255" hint="e.g. Documentary photographer, National Geographic" />
                    <x-admin::rich-editor :name="'bio['.$locale.']'" label="Biography" :value="$member->getTranslation('bio', $locale, false)" />
                </div>
            </x-admin::card>
        @endforeach

        <x-admin::card title="Photo">
            @if ($photo = $member->getFirstMedia(\App\Models\JuryMember::PHOTO))
                <div class="mb-4 flex items-center gap-4">
                    <img src="{{ $photo->getUrl() }}" alt="" class="h-20 w-20 rounded-full object-cover">
                    <x-admin::checkbox name="remove_photo" label="Remove photo" />
                </div>
            @endif
            <x-admin::input name="photo" label="Upload" type="file" accept="image/jpeg,image/png,image/webp" hint="Square portrait, at least 800 × 800 px." />
        </x-admin::card>

        <x-admin::card>
            <x-admin::checkbox name="is_published" label="Show on the website" :checked="$member->is_published" />
        </x-admin::card>

        <div class="flex gap-3">
            <x-admin::button>{{ $member->exists ? 'Save' : 'Add' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.editions.jury.index', $edition)">Cancel</x-admin::button>
        </div>
    </form>

    @if ($member->exists)
        <form method="POST" action="{{ route('admin.editions.jury.destroy', [$edition, $member]) }}" class="mt-8" onsubmit="return confirm('Remove this jury member?')">
            @csrf
            @method('DELETE')
            <x-admin::button variant="danger">Remove</x-admin::button>
        </form>
    @endif
@endsection
