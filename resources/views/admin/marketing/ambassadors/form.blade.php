@extends('admin::layouts.app')

@section('title', $ambassador->exists ? 'Edit ambassador' : 'New ambassador')

@section('content')
    @include('admin::marketing.partials.tabs')

    <form method="POST" enctype="multipart/form-data" action="{{ $ambassador->exists ? route('admin.ambassadors.update', $ambassador) : route('admin.ambassadors.store') }}" class="max-w-3xl space-y-6">
        @csrf
        @if ($ambassador->exists)
            @method('PUT')
        @endif

        <x-admin::card title="Ambassador">
            <div class="grid gap-4 md:grid-cols-2">
                @if ($ambassador->exists)
                    <div>
                        <p class="mb-1.5 text-sm font-medium text-gray-800">Account</p>
                        <p class="text-sm">{{ $ambassador->user->name }} <span class="text-gray-500">· {{ $email }}</span></p>
                    </div>
                @else
                    <x-admin::input name="email" label="Account email" type="email" :value="$email" required hint="The photographer's existing account." />
                @endif
                <x-admin::input name="code" label="Page address" :value="$ambassador->code" required maxlength="40" hint="Lower-case letters, digits and hyphens — the page is /a/your-code." />
                <div class="md:col-span-2">
                    <x-admin::input name="headline" label="Headline" :value="$ambassador->headline" maxlength="160" hint="e.g. “Shoot the monsoon with me — enter the 2027 awards”." />
                </div>
                <div class="md:col-span-2">
                    <x-admin::textarea name="quote" label="Quote" :value="$ambassador->quote" rows="3" hint="In their own words, shown in large type." />
                </div>
                <x-admin::input name="discount_percent" label="Discount for sign-ups (%)" type="number" min="1" max="50" :value="$ambassador->discount_percent" hint="Empty: no discount, sign-ups are only counted." />
                <div>
                    <x-admin::input name="photo" label="Portrait" type="file" accept="image/jpeg,image/png,image/webp" hint="Portrait format works best (4:5)." />
                    @if ($ambassador->photoUrl())
                        <img src="{{ $ambassador->photoUrl() }}" alt="" class="mt-3 h-28 rounded object-cover">
                    @endif
                </div>
                <div class="md:col-span-2">
                    <x-admin::checkbox name="is_active" label="Page is live" :checked="$ambassador->is_active" hint="Paused pages show a 404; past sign-ups stay counted." />
                </div>
            </div>
        </x-admin::card>

        <div class="flex flex-wrap gap-3">
            <x-admin::button icon="check">{{ $ambassador->exists ? 'Save' : 'Create ambassador' }}</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.ambassadors.index')">Cancel</x-admin::button>
        </div>
    </form>

    @if ($ambassador->exists)
        <form method="POST" action="{{ route('admin.ambassadors.destroy', $ambassador) }}" class="mt-10" data-confirm="Remove {{ $ambassador->user->name }} as an ambassador? Their page goes offline; past sign-ups stay counted.">
            @csrf
            @method('DELETE')
            <x-admin::button variant="danger-outline" size="sm" icon="trash">Remove ambassador</x-admin::button>
        </form>
    @endif
@endsection
