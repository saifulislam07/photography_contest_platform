{{-- Self-hosted Trix editor (npm, bundled by Vite). HTML is sanitized again on save. --}}
@props(['name', 'label', 'value' => null, 'hint' => null])

@php($id = str_replace(['[', ']', '.'], '_', $name))
@php($dotted = str_replace(['[', ']'], ['.', ''], $name))

<div>
    <label for="{{ $id }}_editor" class="mb-1 block text-sm font-medium text-gray-700">{{ $label }}</label>
    <input id="{{ $id }}" type="hidden" name="{{ $name }}" value="{{ old($dotted, $value) }}">
    <trix-editor
        id="{{ $id }}_editor"
        input="{{ $id }}"
        data-upload-url="{{ route('admin.editor-images.store') }}"
        @class([
            'trix-content min-h-48 rounded-md border bg-white px-3 py-2 text-sm',
            'border-red-400' => $errors->has($dotted),
            'border-gray-300' => ! $errors->has($dotted),
        ])
    ></trix-editor>
    @if ($hint)
        <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
    @endif
    @error($dotted)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
