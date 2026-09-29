@extends('admin::layouts.app')

@section('title', 'Sponsors — '.$edition->name)

@section('content')
    @php($canEdit = auth()->user()?->can('sponsors.update'))

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">
            <a href="{{ route('admin.editions.show', $edition) }}" class="hover:underline">&larr; {{ $edition->name }}</a>
            · Who supports this edition, at which level, and where they are shown.
        </p>
        <x-admin::button variant="secondary" :href="route('admin.sponsors.index')">All sponsors</x-admin::button>
    </div>

    <div class="grid gap-6 2xl:grid-cols-3">
        <div class="space-y-6 2xl:col-span-2">
            <x-admin::card title="Sponsors in this edition" :flush="true">
                @if ($assignments->isEmpty())
                    <x-admin::empty icon="prizes" title="No sponsors in this edition" text="Add one below." />
                @else
                    <div class="divide-y divide-gray-100">
                        @foreach ($assignments as $assignment)
                            @php($stats = $totals[$assignment->sponsor_id] ?? null)
                            <form method="POST" action="{{ route('admin.editions.sponsors.update', [$edition, $assignment]) }}" class="grid gap-4 px-5 py-4 lg:grid-cols-[14rem_1fr_auto]">
                                @csrf @method('PUT')
                                <fieldset @disabled(! $canEdit) class="contents">
                                    <div class="flex items-start gap-3">
                                        <span class="flex h-12 w-24 shrink-0 items-center justify-center rounded border border-gray-100 bg-white p-1">
                                            @if ($logo = $assignment->sponsor->logoUrl())<img src="{{ $logo }}" alt="" class="max-h-10 max-w-full object-contain">@endif
                                        </span>
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.sponsors.edit', $assignment->sponsor) }}" class="block truncate font-medium hover:text-accent">{{ $assignment->sponsor->name }}</a>
                                            <span class="text-xs text-gray-500">{{ number_format((int) ($stats->impressions ?? 0)) }} impressions · {{ number_format((int) ($stats->clicks ?? 0)) }} clicks</span>
                                        </div>
                                    </div>
                                    <div class="space-y-3">
                                        <div class="flex flex-wrap items-center gap-3">
                                            <select name="tier_id" class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm">
                                                <option value="">No tier</option>
                                                @foreach ($tiers as $tier)
                                                    <option value="{{ $tier->id }}" @selected($assignment->tier_id === $tier->id)>{{ $tier->name }}</option>
                                                @endforeach
                                            </select>
                                            <label class="flex items-center gap-1.5 text-sm">Order <input type="number" name="sort_order" value="{{ $assignment->sort_order }}" min="0" class="w-16 rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
                                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_visible" value="1" @checked($assignment->is_visible) class="rounded text-accent"> Visible</label>
                                        </div>
                                        <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                                            @foreach ($placements as $placement)
                                                <label class="flex items-center gap-1.5 text-xs text-gray-700">
                                                    <input type="checkbox" name="placements[]" value="{{ $placement->value }}" @checked(in_array($placement->value, (array) $assignment->placements, true)) class="rounded text-accent">
                                                    {{ $placement->label() }}
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                    @if ($canEdit)
                                        <div class="flex items-start gap-2 lg:flex-col lg:items-end">
                                            <x-admin::button size="sm">Save</x-admin::button>
                                            <button form="remove-{{ $assignment->id }}" class="text-xs text-red-600 hover:underline">Remove</button>
                                        </div>
                                    @endif
                                </fieldset>
                            </form>
                            @if ($canEdit)
                                <form id="remove-{{ $assignment->id }}" method="POST" action="{{ route('admin.editions.sponsors.destroy', [$edition, $assignment]) }}" data-confirm="Remove {{ $assignment->sponsor->name }} from {{ $edition->name }}?">
                                    @csrf @method('DELETE')
                                </form>
                            @endif
                        @endforeach
                    </div>
                @endif
            </x-admin::card>

            @if ($canEdit)
                <x-admin::card title="Add a sponsor">
                    @if ($available->isEmpty())
                        <p class="text-sm text-gray-500">Every sponsor is already in this edition. <a href="{{ route('admin.sponsors.create') }}" class="text-accent hover:underline">Create a new sponsor</a>.</p>
                    @else
                        <form method="POST" action="{{ route('admin.editions.sponsors.store', $edition) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            <label class="text-sm"><span class="mb-1 block font-medium text-gray-700">Sponsor</span>
                                <select name="sponsor_id" required class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                    @foreach ($available as $sponsor)<option value="{{ $sponsor->id }}">{{ $sponsor->name }}</option>@endforeach
                                </select></label>
                            <label class="text-sm"><span class="mb-1 block font-medium text-gray-700">Tier</span>
                                <select name="tier_id" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                    <option value="">No tier</option>
                                    @foreach ($tiers as $tier)<option value="{{ $tier->id }}">{{ $tier->name }}</option>@endforeach
                                </select></label>
                            <x-admin::button icon="plus">Add</x-admin::button>
                        </form>
                        @error('sponsor_id')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    @endif
                </x-admin::card>
            @endif
        </div>

        <x-admin::card title="Tiers" description="Rank 1 is the top level. The Sponsors page groups sponsors by tier.">
            <div class="space-y-4">
                @foreach ($tiers as $tier)
                    <form method="POST" action="{{ route('admin.editions.sponsor-tiers.update', [$edition, $tier]) }}" class="space-y-2 rounded-lg border border-gray-100 p-3">
                        @csrf @method('PUT')
                        <fieldset @disabled(! $canEdit) class="space-y-2">
                            <div class="flex gap-2">
                                <input name="name" value="{{ $tier->name }}" required maxlength="80" class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium">
                                <input type="number" name="rank" value="{{ $tier->rank }}" min="1" max="99" class="w-16 rounded-lg border border-gray-300 px-2 py-1.5 text-sm" title="Rank">
                            </div>
                            @foreach ($locales as $locale => $localeName)
                                <textarea name="benefits[{{ $locale }}]" rows="2" placeholder="Benefits{{ count($locales) > 1 ? ' — '.$localeName : '' }}" class="block w-full rounded-lg border border-gray-300 px-3 py-1.5 text-xs">{{ $tier->getTranslation('benefits', $locale, false) }}</textarea>
                            @endforeach
                            <div class="flex items-center justify-between">
                                <span class="text-xs text-gray-500">{{ $tier->assignments_count }} {{ \Illuminate\Support\Str::plural('sponsor', $tier->assignments_count) }}</span>
                                @if ($canEdit)
                                    <span class="flex items-center gap-3">
                                        <button form="tier-delete-{{ $tier->id }}" class="text-xs text-red-600 hover:underline">Delete</button>
                                        <x-admin::button size="sm" variant="secondary">Save</x-admin::button>
                                    </span>
                                @endif
                            </div>
                        </fieldset>
                    </form>
                    @if ($canEdit)
                        <form id="tier-delete-{{ $tier->id }}" method="POST" action="{{ route('admin.editions.sponsor-tiers.destroy', [$edition, $tier]) }}" data-confirm="Delete the tier {{ $tier->name }}? Its sponsors stay, without a tier.">
                            @csrf @method('DELETE')
                        </form>
                    @endif
                @endforeach

                @if ($canEdit)
                    <form method="POST" action="{{ route('admin.editions.sponsor-tiers.store', $edition) }}" class="flex gap-2 border-t border-gray-100 pt-4">
                        @csrf
                        <input name="name" required maxlength="80" placeholder="New tier, e.g. Gold" class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-1.5 text-sm">
                        <input type="number" name="rank" value="{{ $tiers->count() + 1 }}" min="1" max="99" class="w-16 rounded-lg border border-gray-300 px-2 py-1.5 text-sm">
                        <x-admin::button size="sm" icon="plus">Add</x-admin::button>
                    </form>
                @endif
            </div>
        </x-admin::card>
    </div>
@endsection
