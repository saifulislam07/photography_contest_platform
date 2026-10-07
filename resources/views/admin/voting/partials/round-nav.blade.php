{{-- Header of one People's Choice round: name, status, dates and its sub-pages. --}}
@php
    $sections = [
        'admin.editions.voting.show' => ['Overview & pool', route('admin.editions.voting.show', [$edition, $round])],
        'admin.editions.voting.ranking' => ['Ranking & prize', route('admin.editions.voting.ranking', [$edition, $round])],
        'admin.editions.voting.review' => ['Fraud review', route('admin.editions.voting.review', [$edition, $round])],
    ];
    $local = fn ($at) => $at ? $edition->toLocal($at)->format('j M Y, H:i') : '—';
@endphp

<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div class="min-w-0">
        <p class="text-sm text-gray-500"><a href="{{ route('admin.editions.voting.index', $edition) }}" class="hover:underline">&larr; All public votes</a></p>
        <h2 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold">
            {{ $round->title() }}
            <x-admin::badge :tone="$round->status->tone()">{{ $round->status->label() }}</x-admin::badge>
            @if ($round->status === \App\Enums\VotingStatus::Open && $round->opens_at?->isFuture())
                <x-admin::badge tone="amber">Scheduled</x-admin::badge>
            @elseif ($round->isAcceptingVotes())
                <x-admin::badge tone="green">Taking votes</x-admin::badge>
            @endif
        </h2>
        <p class="mt-1 text-sm text-gray-500">
            {{ $round->pool->label() }} · {{ $round->votes_per_voter }} {{ \Illuminate\Support\Str::plural('vote', $round->votes_per_voter) }} per voter and category
            · {{ $local($round->opens_at) }} → {{ $local($round->closes_at) }} ({{ $edition->timezone }})
            @if ($round->isPublic()) · <a href="{{ route('voting.round', $round) }}" target="_blank" rel="noopener" class="text-accent hover:underline">Public page ↗</a>@endif
        </p>
    </div>
    @can('voting.manage')
        <x-admin::button variant="secondary" size="sm" icon="pencil" :href="route('admin.editions.voting.edit', [$edition, $round])">Edit</x-admin::button>
    @endcan
</div>

<nav class="-mx-4 mb-6 overflow-x-auto px-4 sm:mx-0 sm:px-0" aria-label="Public vote sections">
    <div class="inline-flex min-w-full gap-1 border-b border-line sm:min-w-0">
        @foreach ($sections as $name => [$sectionLabel, $url])
            @php($active = request()->routeIs($name))
            <a href="{{ $url }}" @class([
                '-mb-px shrink-0 whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium transition',
                'border-ink text-ink' => $active,
                'border-transparent text-gray-500 hover:text-ink' => ! $active,
            ]) @if ($active) aria-current="page" @endif>
                {{ $sectionLabel }}
                @if ($name === 'admin.editions.voting.review' && ($totals['flagged'] ?? 0) > 0)
                    <span class="ml-1 rounded-full bg-red-100 px-1.5 text-xs text-red-700 tabular-nums">{{ number_format($totals['flagged']) }}</span>
                @endif
            </a>
        @endforeach
    </div>
</nav>
