@extends('admin::layouts.app')

@section('title', $sponsor->exists ? $sponsor->name : 'New sponsor')

@section('content')
    <a href="{{ route('admin.sponsors.index') }}" class="text-sm text-gray-500 hover:text-ink">← Sponsors</a>

    <div class="mt-4 grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ $sponsor->exists ? route('admin.sponsors.update', $sponsor) : route('admin.sponsors.store') }}"
              enctype="multipart/form-data" class="space-y-6 xl:col-span-2">
            @csrf
            @if ($sponsor->exists) @method('PUT') @endif

            <x-admin::card title="Sponsor">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin::input name="name" label="Name" :value="old('name', $sponsor->name)" required maxlength="120" />
                    <x-admin::input name="website" label="Website" type="url" :value="old('website', $sponsor->website)" placeholder="https://" hint="Clicks go through a counting redirect, with UTM parameters." />
                    <x-admin::input name="contact_name" label="Contact name" :value="old('contact_name', $sponsor->contact_name)" />
                    <x-admin::input name="contact_email" label="Contact email" type="email" :value="old('contact_email', $sponsor->contact_email)" />
                </div>
            </x-admin::card>

            <x-admin::card title="Logos" description="SVG or a transparent PNG/WebP works best. The dark version is used on dark backgrounds.">
                <div class="grid gap-6 sm:grid-cols-2">
                    @foreach ([\App\Models\Sponsor::LOGO => ['logo', 'Logo (for light backgrounds)', 'bg-white'], \App\Models\Sponsor::LOGO_DARK => ['logo_dark', 'Logo for dark backgrounds (optional)', 'bg-gray-900']] as $collection => [$field, $label, $bg])
                        <div>
                            <p class="mb-2 text-sm font-medium text-gray-700">{{ $label }}</p>
                            <div class="mb-3 flex h-24 items-center justify-center rounded-lg border border-gray-200 {{ $bg }} p-3">
                                @if ($sponsor->exists && ($url = $sponsor->getFirstMediaUrl($collection)))
                                    <img src="{{ $url }}" alt="" class="max-h-16 max-w-full object-contain">
                                @else
                                    <span class="text-xs text-gray-400">No logo</span>
                                @endif
                            </div>
                            <input type="file" name="{{ $field }}" accept=".svg,.png,.webp,.jpg,.jpeg" class="block w-full text-sm">
                            @error($field)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            @if ($field === 'logo_dark' && $sponsor->exists && $sponsor->getFirstMediaUrl($collection))
                                <div class="mt-2"><x-admin::checkbox name="remove_logo_dark" label="Remove the dark logo" /></div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-admin::card>

            @foreach ($locales as $locale => $localeName)
                <x-admin::card :title="count($locales) > 1 ? 'Description — '.$localeName : 'Description'" description="Shown on the public Sponsors page.">
                    <x-admin::textarea :name="'description['.$locale.']'" label="About the sponsor (HTML)" rows="4" :value="old('description.'.$locale, $sponsor->getTranslation('description', $locale, false))" />
                </x-admin::card>
            @endforeach

            @canany(['sponsors.create', 'sponsors.update'])
                <x-admin::button>{{ $sponsor->exists ? 'Save sponsor' : 'Add sponsor' }}</x-admin::button>
            @endcanany
        </form>

        @if ($sponsor->exists)
            <div class="space-y-6">
                <x-admin::card title="Editions">
                    @forelse ($sponsor->editions as $edition)
                        <a href="{{ route('admin.editions.sponsors.index', $edition) }}" class="flex justify-between py-1.5 text-sm hover:text-accent">
                            <span>{{ $edition->name }}</span>
                            <span class="text-xs text-gray-500">{{ $edition->assignment->is_visible ? 'visible' : 'hidden' }}</span>
                        </a>
                    @empty
                        <p class="text-sm text-gray-500">Not in any edition yet.</p>
                    @endforelse
                    <a href="{{ route('admin.sponsors.report', $sponsor) }}" class="mt-3 inline-block text-sm font-medium text-accent hover:underline">Exposure report →</a>
                </x-admin::card>

                <x-admin::card title="Report access" description="People at the sponsor can sign in to see this sponsor's report — and nothing else.">
                    <ul class="mb-4 space-y-2 text-sm">
                        @forelse ($sponsor->viewers as $viewer)
                            <li class="flex items-center justify-between gap-2">
                                <span>{{ $viewer->name }}<span class="block text-xs text-gray-500">{{ $viewer->email }}</span></span>
                                @can('sponsors.update')
                                    <form method="POST" action="{{ route('admin.sponsors.viewers.destroy', [$sponsor, $viewer]) }}" data-confirm="Remove report access for {{ $viewer->email }}?">
                                        @csrf @method('DELETE')
                                        <button class="text-xs text-red-600 hover:underline">Remove</button>
                                    </form>
                                @endcan
                            </li>
                        @empty
                            <li class="text-gray-500">Nobody yet.</li>
                        @endforelse
                    </ul>
                    @can('sponsors.update')
                        <form method="POST" action="{{ route('admin.sponsors.viewers.store', $sponsor) }}" class="space-y-3">
                            @csrf
                            <x-admin::input name="name" label="Name" :value="old('name', $sponsor->contact_name)" required />
                            <x-admin::input name="email" label="Email" type="email" :value="old('email', $sponsor->contact_email)" required />
                            <x-admin::button size="sm" icon="mail">Send access</x-admin::button>
                        </form>
                    @endcan
                </x-admin::card>

                @can('sponsors.delete')
                    <form method="POST" action="{{ route('admin.sponsors.destroy', $sponsor) }}" data-confirm="Delete {{ $sponsor->name }}? It leaves every edition, its statistics are deleted and sponsor awards lose the link.">
                        @csrf @method('DELETE')
                        <x-admin::button variant="danger-outline" size="sm" icon="trash">Delete sponsor</x-admin::button>
                    </form>
                @endcan
            </div>
        @endif
    </div>
@endsection
