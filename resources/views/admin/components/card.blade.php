@props(['title' => null])

<section {{ $attributes->class('rounded-lg border border-gray-200 bg-white') }}>
    @if ($title || isset($actions))
        <header class="flex items-center justify-between border-b border-gray-200 px-5 py-3">
            <h2 class="font-semibold">{{ $title }}</h2>
            {{ $actions ?? '' }}
        </header>
    @endif
    <div class="p-5">
        {{ $slot }}
    </div>
</section>
