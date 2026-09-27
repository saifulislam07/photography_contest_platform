@props(['icon' => 'inbox', 'title', 'text' => null])

<div {{ $attributes->class('flex flex-col items-center px-6 py-12 text-center') }}>
    <span class="grid size-12 place-items-center rounded-full bg-gray-100 text-gray-500"><x-admin::icon :name="$icon" size="size-6" /></span>
    <p class="mt-4 font-medium">{{ $title }}</p>
    @if ($text)
        <p class="mt-1 max-w-sm text-sm text-gray-500">{{ $text }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
