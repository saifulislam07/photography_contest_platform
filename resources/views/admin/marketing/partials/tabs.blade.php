{{-- Admin → Marketing sections (Phase 24). --}}
@php
    $tabs = [
        'admin.campaigns.*' => ['Campaigns', 'mail', route('admin.campaigns.index')],
        'admin.referrals.*' => ['Referrals', 'users', route('admin.referrals.index')],
        'admin.ambassadors.*' => ['Ambassadors', 'user', route('admin.ambassadors.index')],
    ];
@endphp

<nav class="-mx-4 mb-6 overflow-x-auto px-4 sm:mx-0 sm:px-0" aria-label="Marketing sections">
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
