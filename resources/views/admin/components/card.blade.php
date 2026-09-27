@props(['title' => null, 'description' => null, 'flush' => false])

<section {{ $attributes->class('overflow-hidden rounded-xl border border-line bg-white shadow-xs') }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <div>
                <h2 class="text-[15px] font-semibold">{{ $title }}</h2>
                @if ($description)
                    <p class="mt-0.5 text-sm text-gray-500">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif
    <div @class(['p-5' => ! $flush])>
        {{ $slot }}
    </div>
</section>
