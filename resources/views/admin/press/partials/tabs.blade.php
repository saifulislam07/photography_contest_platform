@php
    $pending = \App\Models\PressRequest::query()->where('status', 'pending')->count();
    $tabs = [
        'admin.press.requests.*' => ['Access requests', route('admin.press.requests.index'), 'users', $pending],
        'admin.press.assets.*' => ['Press kit', route('admin.press.assets.index'), 'pages', 0],
    ];
@endphp

<nav class="-mx-4 mb-6 overflow-x-auto px-4 sm:mx-0 sm:px-0" aria-label="Press sections">
    <div class="inline-flex min-w-full gap-1 rounded-xl border border-line bg-white p-1 shadow-xs sm:min-w-0">
        @foreach ($tabs as $pattern => [$tabLabel, $url, $icon, $badge])
            @php($active = request()->routeIs($pattern))
            <a href="{{ $url }}"
               @class([
                   'inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium transition',
                   'bg-ink text-white shadow-xs' => $active,
                   'text-gray-600 hover:bg-gray-100 hover:text-ink' => ! $active,
               ])
               @if ($active) aria-current="page" @endif
            >
                <x-admin::icon :name="$icon" size="size-4" />{{ $tabLabel }}
                @if ($badge)<span class="rounded-full bg-accent px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white">{{ $badge }}</span>@endif
            </a>
        @endforeach
    </div>
</nav>
