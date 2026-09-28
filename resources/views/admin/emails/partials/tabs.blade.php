@php
    $tabs = [
        'admin.emails.templates.*' => ['Templates', 'mail', route('admin.emails.templates.index')],
        'admin.emails.log' => ['Delivery log', 'activity', route('admin.emails.log')],
        'admin.emails.suppressions.*' => ['Suppressions', 'warning', route('admin.emails.suppressions.index')],
    ];
@endphp

<nav class="-mx-4 mb-6 overflow-x-auto px-4 sm:mx-0 sm:px-0" aria-label="Email sections">
    <div class="inline-flex min-w-full gap-1 rounded-xl border border-line bg-white p-1 shadow-xs sm:min-w-0">
        @foreach ($tabs as $pattern => [$tabLabel, $icon, $url])
            @php($active = request()->routeIs($pattern))
            <a href="{{ $url }}"
               @class([
                   'inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium transition',
                   'bg-ink text-white shadow-xs' => $active,
                   'text-gray-600 hover:bg-gray-100 hover:text-ink' => ! $active,
               ])
               @if ($active) aria-current="page" @endif
            ><x-admin::icon :name="$icon" size="size-4" />{{ $tabLabel }}</a>
        @endforeach
    </div>
</nav>
