@php
    $tabs = [
        'admin.editions.results.index' => ['Overview', 'check', route('admin.editions.results.index', $edition)],
        'admin.editions.results.entries' => ['Entry results', 'photo', route('admin.editions.results.entries', $edition)],
        'admin.editions.results.awards' => ['Awards', 'prizes', route('admin.editions.results.awards', $edition)],
        'admin.editions.results.certificates*' => ['Certificates', 'terms', route('admin.editions.results.certificates', $edition)],
    ];
    if (auth()->user()?->can('voting.view')) {
        $tabs['admin.editions.voting.*'] = ["People's Choice", 'users', route('admin.editions.voting.index', $edition)];
    }
@endphp

<p class="mb-3 flex flex-wrap items-center gap-2 text-sm text-gray-600">
    <a href="{{ route('admin.editions.show', $edition) }}" class="hover:underline">&larr; {{ $edition->name }}</a>
    ·
    @if ($edition->resultsArePublished())
        <x-admin::badge tone="green">Published {{ $edition->toLocal($edition->results_published_at)->format('j M Y, H:i') }}</x-admin::badge>
    @else
        <x-admin::badge tone="amber">Embargoed — entrants see nothing yet</x-admin::badge>
    @endif
</p>

<nav class="-mx-4 mb-6 overflow-x-auto px-4 sm:mx-0 sm:px-0" aria-label="Results sections">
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
        @can('payouts.view')
            <a href="{{ route('admin.payouts.index') }}" class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-100 hover:text-ink">
                <x-admin::icon name="money" size="size-4" />Prize payouts
            </a>
        @endcan
    </div>
</nav>
