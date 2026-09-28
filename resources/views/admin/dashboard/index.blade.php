@extends('admin::layouts.app')

@section('title', 'Dashboard')

@section('content')
    @php($maxSignups = max(1, ...array_values($signups)))

    {{-- Current edition --}}
    <section class="mb-6 overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm text-gray-500">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</p>
                @if ($edition)
                    <h2 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold">
                        {{ $edition->name }}
                        <x-admin::phase-badge :phase="$edition->phase" :forced="$edition->forced" />
                    </h2>
                    @if ($edition->nextPhase && $edition->nextPhaseAt)
                        <p class="mt-1 text-sm text-gray-600">
                            {{ $edition->nextPhase->label() }} starts {{ $edition->nextPhaseAt->diffForHumans() }}
                            · <x-admin::local-time :at="$edition->nextPhaseAt" />
                        </p>
                    @endif
                @else
                    <h2 class="mt-1 text-xl font-semibold">No active edition</h2>
                    <p class="mt-1 text-sm text-gray-600">Create an edition and activate it to open the contest.</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($edition)
                    @can('editions.view')
                        <x-admin::button variant="secondary" icon="editions" :href="route('admin.editions.show', $edition->id)">Manage edition</x-admin::button>
                    @endcan
                @else
                    @can('editions.create')
                        <x-admin::button icon="plus" :href="route('admin.editions.create')">New edition</x-admin::button>
                    @endcan
                @endif
            </div>
        </div>
    </section>

    {{-- Submission period of the active edition --}}
    @if ($entries || $sales)
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @if ($entries)
                <x-admin::stat label="Submitted entries" :value="number_format($entries['byStatus']['submitted'])" icon="photo" tone="green"
                    :hint="number_format($entries['byStatus']['draft'] + $entries['byStatus']['in_cart'] + $entries['byStatus']['pending_payment']).' not paid yet'"
                    :href="route('admin.entries.index', ['status' => 'submitted'])" />
            @endif
            @if ($sales)
                <x-admin::stat label="Paid orders" :value="number_format($sales['total'])" icon="money" tone="blue"
                    :hint="number_format($sales['today']).' today'" :href="route('admin.orders.index')" />
                <x-admin::stat label="Revenue (this edition)" icon="chart" tone="accent"
                    :value="collect($sales['revenue'])->map(fn ($r) => (new \App\Data\Money($r['gross'], $r['currency']))->format())->implode(' · ') ?: '—'"
                    hint="Paid orders, before refunds" />
            @endif
            @if ($entries)
                <x-admin::stat label="Duplicate flags to review" :value="number_format($entries['duplicates'])" icon="warning"
                    :tone="$entries['duplicates'] > 0 ? 'amber' : 'gray'" :href="route('admin.duplicates.index')" />
            @endif
        </div>
    @endif

    {{-- Key numbers --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Photographers" :value="number_format($counts['photographers'])" icon="users" tone="accent"
            :hint="'+'.number_format($counts['newPhotographers']).' in the last 7 days'" />
        <x-admin::stat label="Photos ready (this edition)" :value="number_format($counts['readyUploads'])" icon="photo" tone="blue" />
        <x-admin::stat label="Newsletter subscribers" :value="number_format($counts['subscribers'])" icon="subscribers" tone="green"
            :hint="number_format($counts['notifyRequests']).' waiting for the next edition'" />
        <x-admin::stat label="Open messages" :value="number_format($counts['openMessages'])" icon="inbox" tone="amber"
            :href="auth()->user()->can('cms.view') ? route('admin.contact-messages.index') : null" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-admin::card title="New photographers" description="Sign-ups per day, last 14 days">
                <div class="flex h-40 items-end gap-1.5" role="img" aria-label="Sign-ups per day">
                    @foreach ($signups as $day => $count)
                        <div class="group relative flex h-full flex-1 flex-col justify-end">
                            <div class="rounded-t bg-accent/80 transition group-hover:bg-accent" style="height: {{ max(2, round($count / $maxSignups * 100)) }}%"></div>
                            <span class="pointer-events-none absolute -top-7 left-1/2 hidden -translate-x-1/2 rounded bg-ink px-1.5 py-0.5 text-[11px] whitespace-nowrap text-white group-hover:block">{{ $count }} · {{ \Illuminate\Support\Carbon::parse($day)->format('j M') }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex justify-between text-[11px] text-gray-400">
                    <span>{{ \Illuminate\Support\Carbon::parse(array_key_first($signups))->format('j M') }}</span>
                    <span>Today</span>
                </div>
            </x-admin::card>

            <x-admin::card title="Latest photographers" :flush="true">
                @if ($latestPhotographers->isEmpty())
                    <x-admin::empty icon="users" title="No photographers yet" />
                @else
                    <table>
                        <thead><tr><th>Name</th><th class="hidden sm:table-cell">Country</th><th class="text-right">Joined</th></tr></thead>
                        <tbody>
                            @foreach ($latestPhotographers as $photographer)
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-gray-100 text-xs font-semibold text-gray-600">{{ mb_strtoupper(mb_substr($photographer->name, 0, 1)) }}</span>
                                            <div class="min-w-0">
                                                <p class="truncate font-medium">{{ $photographer->name }}</p>
                                                <p class="truncate text-xs text-gray-500">{{ $photographer->email }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="hidden text-gray-600 sm:table-cell">{{ $photographer->country ?? '—' }}</td>
                                    <td class="text-right text-gray-500">{{ $photographer->created_at?->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-admin::card>
            @if ($entries)
                @php($maxCategory = max([1, ...array_column($entries['perCategory'], 'count')]))
                @php($totalEntries = max(1, array_sum($entries['byStatus'])))
                <div class="grid gap-6 lg:grid-cols-2">
                    <x-admin::card title="Entries by status">
                        <div class="mb-4 flex h-2.5 overflow-hidden rounded-full bg-gray-100">
                            @foreach ($entries['byStatus'] as $status => $count)
                                @php($tone = \App\Enums\EntryStatus::from($status)->tone())
                                <div @class([
                                    'bg-gray-300' => $tone === 'gray', 'bg-blue-400' => $tone === 'blue', 'bg-emerald-500' => $tone === 'green',
                                    'bg-amber-400' => $tone === 'amber', 'bg-red-400' => $tone === 'red',
                                ]) style="width: {{ $count / $totalEntries * 100 }}%"></div>
                            @endforeach
                        </div>
                        <ul class="space-y-2 text-sm">
                            @foreach ($entries['byStatus'] as $status => $count)
                                <li class="flex items-center justify-between">
                                    <a href="{{ route('admin.entries.index', ['status' => $status]) }}" class="hover:text-accent">
                                        <x-admin::badge :tone="\App\Enums\EntryStatus::from($status)->tone()">{{ \App\Enums\EntryStatus::from($status)->label() }}</x-admin::badge>
                                    </a>
                                    <span class="tabular-nums text-gray-700">{{ number_format($count) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </x-admin::card>

                    <x-admin::card title="Submitted per category">
                        @if ($entries['perCategory'] === [])
                            <p class="text-sm text-gray-500">No categories yet.</p>
                        @else
                            <ul class="space-y-3 text-sm">
                                @foreach ($entries['perCategory'] as $row)
                                    <li>
                                        <div class="mb-1 flex justify-between gap-3"><span class="truncate">{{ $row['name'] }}</span><span class="tabular-nums text-gray-600">{{ number_format($row['count']) }}</span></div>
                                        <div class="h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-accent/80" style="width: {{ max(1, $row['count'] / $maxCategory * 100) }}%"></div></div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-admin::card>
                </div>
            @endif
        </div>

        <div class="space-y-6">
            @if ($sales)
                <x-admin::card title="Latest orders" :flush="true">
                    <x-slot:actions>
                        <a href="{{ route('admin.orders.index') }}" class="text-sm text-accent hover:underline">View all</a>
                    </x-slot:actions>
                    @forelse ($sales['latest'] as $order)
                        <a href="{{ route('admin.orders.show', $order) }}" class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50">
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium">{{ $order->user?->name }}</span>
                                <span class="block truncate text-xs text-gray-500"><span class="font-mono">{{ $order->number }}</span> · {{ $order->items_count }} {{ \Illuminate\Support\Str::plural('entry', $order->items_count) }} · {{ $order->paid_at?->diffForHumans() }}</span>
                            </span>
                            <span class="shrink-0 text-sm tabular-nums">{{ $order->totalMoney()->format() }}</span>
                        </a>
                    @empty
                        <x-admin::empty icon="money" title="No paid orders yet" />
                    @endforelse
                </x-admin::card>
            @endif

            @can('cms.view')
                <x-admin::card title="Contact inbox" :flush="true">
                    <x-slot:actions>
                        <a href="{{ route('admin.contact-messages.index') }}" class="text-sm text-accent hover:underline">View all</a>
                    </x-slot:actions>
                    @forelse ($openMessages as $message)
                        <a href="{{ route('admin.contact-messages.show', $message) }}" class="block border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50">
                            <p class="truncate text-sm font-medium">{{ $message->subject }}</p>
                            <p class="truncate text-xs text-gray-500">{{ $message->name }} · {{ $message->created_at?->diffForHumans() }}</p>
                        </a>
                    @empty
                        <x-admin::empty icon="check" title="Inbox zero" text="Every message has been handled." />
                    @endforelse
                </x-admin::card>
            @endcan

            <x-admin::card title="Recent activity">
                @if ($activity->isEmpty())
                    <p class="text-sm text-gray-500">Nothing logged yet.</p>
                @else
                    <ol class="relative space-y-4 border-l border-line pl-5">
                        @foreach ($activity as $entry)
                            <li class="relative">
                                <span class="absolute top-1.5 -left-6.25 size-2.5 rounded-full border-2 border-white bg-gray-300 ring-1 ring-line"></span>
                                <p class="text-sm">{{ $entry->description }}</p>
                                <p class="text-xs text-gray-500">{{ $entry->causer?->name ?? 'System' }} · {{ $entry->created_at?->diffForHumans() }}</p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-admin::card>
        </div>
    </div>
@endsection
