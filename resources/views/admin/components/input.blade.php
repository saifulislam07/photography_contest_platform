@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null])

@php($id = str_replace(['[', ']', '.'], '_', $name))
@php($dotted = str_replace(['[', ']'], ['.', ''], $name))

<div>
    <label for="{{ $id }}" class="mb-1.5 block text-sm font-medium text-gray-800">{{ $label }}</label>
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ old($dotted, $value) }}"
        {{ $attributes->class([
            'block w-full rounded-lg border px-3 py-2 text-sm shadow-xs transition focus:border-accent focus:outline-none focus:ring-4 focus:ring-accent/10',
            'border-red-400' => $errors->has($dotted),
            'border-gray-300' => ! $errors->has($dotted),
            'bg-white file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200' => $type === 'file',
            'py-1.5' => $type === 'file',
        ]) }}
    >
    @if ($hint)
        <p class="mt-1.5 text-xs text-gray-500">{{ $hint }}</p>
    @endif
    @error($dotted)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
