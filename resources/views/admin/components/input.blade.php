@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null])

@php($id = str_replace(['[', ']', '.'], '_', $name))
@php($dotted = str_replace(['[', ']'], ['.', ''], $name))

<div>
    <label for="{{ $id }}" class="mb-1 block text-sm font-medium text-gray-700">{{ $label }}</label>
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ old($dotted, $value) }}"
        {{ $attributes->class([
            'block w-full rounded-md border px-3 py-2 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-accent/30',
            'border-red-400' => $errors->has($dotted),
            'border-gray-300' => ! $errors->has($dotted),
        ]) }}
    >
    @if ($hint)
        <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
    @endif
    @error($dotted)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
