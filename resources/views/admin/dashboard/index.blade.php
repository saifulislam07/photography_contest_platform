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
            {{-- DASHBOARD SLOT: Phase 13 adds entries, revenue and conversion widgets here. --}}
        </div>

        <div class="space-y-6">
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
