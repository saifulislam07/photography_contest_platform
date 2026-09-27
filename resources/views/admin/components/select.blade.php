@props(['name', 'label', 'options' => [], 'value' => null, 'placeholder' => null, 'hint' => null])

@php($id = str_replace(['[', ']', '.'], '_', $name))
@php($dotted = str_replace(['[', ']'], ['.', ''], $name))
@php($selected = (string) old($dotted, $value))

<div>
    <label for="{{ $id }}" class="mb-1.5 block text-sm font-medium text-gray-800">{{ $label }}</label>
    <select
        id="{{ $id }}"
        name="{{ $name }}"
        {{ $attributes->class([
            'block w-full rounded-lg border bg-white px-3 py-2 text-sm shadow-xs transition focus:border-accent focus:outline-none focus:ring-4 focus:ring-accent/10',
            'border-red-400' => $errors->has($dotted),
            'border-gray-300' => ! $errors->has($dotted),
        ]) }}
    >
        @if ($placeholder)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($hint)
        <p class="mt-1.5 text-xs text-gray-500">{{ $hint }}</p>
    @endif
    @error($dotted)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
