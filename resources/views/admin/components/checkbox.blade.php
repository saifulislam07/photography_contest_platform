@props(['name', 'label', 'checked' => false, 'hint' => null])

@php($dotted = str_replace(['[', ']'], ['.', ''], $name))

<div>
    <input type="hidden" name="{{ $name }}" value="0">
    <label class="flex items-start gap-2 text-sm text-gray-700">
        <input type="checkbox" name="{{ $name }}" value="1" class="mt-0.5 size-4 rounded border-gray-300 accent-[var(--color-accent)]" @checked(old($dotted, $checked))>
        <span>
            {{ $label }}
            @if ($hint)
                <span class="block text-xs text-gray-500">{{ $hint }}</span>
            @endif
        </span>
    </label>
    @error($dotted)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
