@extends('admin::layouts.app')

@section('title', 'Entry fees')

@section('breadcrumb')
    <a href="{{ route('admin.editions.show', $edition) }}" class="hover:text-ink">{{ $edition->name }}</a> / Entry fees
@endsection

@section('content')
    @php
        $priceFields = ['first_entry' => 'First / each entry', 'additional_entry' => 'Each additional', 'bundle_size' => 'Bundle size', 'bundle_price' => 'Bundle price'];
        $field = fn (int $i, string $name) => "tiers.{$i}.{$name}";
    @endphp

    <x-admin::card class="mb-6">
        <div class="grid gap-4 text-sm text-gray-600 md:grid-cols-3">
            @foreach ($models as $value => $label)
                <div>
                    <p class="font-medium text-ink">{{ $label }}</p>
                    <p class="mt-1">
                        @switch($value)
                            @case('per_entry') Every entry costs the “first / each entry” price. @break
                            @case('per_category_first_plus_additional') In each category the first entry costs the first price, further entries the additional price. @break
                            @case('bundle') In each category every full bundle costs the bundle price; the rest cost the single price. @break
                        @endswitch
                    </p>
                </div>
            @endforeach
        </div>
        <p class="mt-4 text-xs text-gray-500">Prices in major units (25 or 25.50). A period without prices has no fees; leave the category of an extra row empty to skip it. Entrants from Bangladesh pay BDT, everyone else USD.</p>
    </x-admin::card>

    <form method="POST" action="{{ route('admin.editions.fees.update', $edition) }}" class="space-y-6">
        @csrf
        @method('PUT')

        @foreach ($phases as $phase)
            <x-admin::card :title="$phase->label()" :flush="true">
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th class="w-56">Applies to</th>
                                <th class="w-64">Pricing model</th>
                                @foreach ($currencies as $currency)
                                    <th>{{ $currency }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $i => $row)
                                @continue($row['phase'] !== $phase->value)
                                <tr class="align-top">
                                    <td>
                                        <input type="hidden" name="tiers[{{ $i }}][phase]" value="{{ $row['phase'] }}">
                                        <input type="hidden" name="tiers[{{ $i }}][default]" value="{{ $row['default'] ? 1 : 0 }}">
                                        @if ($row['default'])
                                            <p class="pt-2 font-medium">All categories</p>
                                            <p class="text-xs text-gray-500">Default fee</p>
                                        @else
                                            <select name="tiers[{{ $i }}][category_id]" class="w-full rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-sm" aria-label="Category">
                                                <option value="">{{ $row['category_id'] ? '— remove —' : '+ Add a category fee' }}</option>
                                                @foreach ($categories as $id => $name)
                                                    <option value="{{ $id }}" @selected((string) old($field($i, 'category_id'), $row['category_id']) === (string) $id)>{{ $name }}</option>
                                                @endforeach
                                            </select>
                                            @error($field($i, 'category_id')) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                        @endif
                                    </td>
                                    <td>
                                        <select name="tiers[{{ $i }}][pricing_model]" class="w-full rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-sm" aria-label="Pricing model">
                                            @foreach ($models as $value => $label)
                                                <option value="{{ $value }}" @selected(old($field($i, 'pricing_model'), $row['pricing_model']) === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    @foreach ($currencies as $currency)
                                        <td>
                                            <div class="grid grid-cols-2 gap-2">
                                                @foreach ($priceFields as $key => $label)
                                                    @php($name = "tiers.{$i}.prices.{$currency}.{$key}")
                                                    <label class="block">
                                                        <span class="block text-[11px] text-gray-500">{{ $label }}</span>
                                                        <input type="number" step="{{ $key === 'bundle_size' ? 1 : '0.01' }}" min="0"
                                                               name="tiers[{{ $i }}][prices][{{ $currency }}][{{ $key }}]"
                                                               value="{{ old($name, $row['prices'][$currency][$key] ?? '') }}"
                                                               @class(['w-full rounded-md border px-2 py-1 text-sm tabular-nums', 'border-red-400' => $errors->has($name), 'border-gray-300' => ! $errors->has($name)])>
                                                    </label>
                                                @endforeach
                                            </div>
                                            @foreach ($priceFields as $key => $label)
                                                @error("tiers.{$i}.prices.{$currency}.{$key}") <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                            @endforeach
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin::card>
        @endforeach

        @can('editions.update')
            <x-admin::button>Save fees</x-admin::button>
        @endcan
    </form>
@endsection
