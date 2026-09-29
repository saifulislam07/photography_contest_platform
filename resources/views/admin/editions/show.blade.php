@extends('admin::layouts.app')

@section('title', $edition->name)

@section('header-actions')
    <x-admin::button variant="secondary" :href="route('admin.editions.index')">All editions</x-admin::button>
@endsection

@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Status --}}
            <x-admin::card title="Status">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-gray-500">Current phase</dt>
                        <dd class="mt-1"><x-admin::phase-badge :phase="$edition->current_phase" :forced="$edition->isForced()" /></dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Active</dt>
                        <dd class="mt-1 font-medium">{{ $edition->is_active ? 'Yes — this edition drives the site' : 'No' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Next change</dt>
                        <dd class="mt-1">
                            @if ($nextWindow)
                                <span class="font-medium">{{ $nextWindow->phase->label() }}</span>
                                at {{ $edition->toLocal($nextWindow->starts_at)->format('D j M Y, H:i') }} ({{ $edition->timezone }})
                                <x-admin::local-time :at="$nextWindow->starts_at" class="block text-xs" />
                            @elseif ($edition->isForced())
                                <span class="text-gray-500">None while the phase is forced</span>
                            @else
                                <span class="text-gray-500">No further phases scheduled</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Timezone / currency</dt>
                        <dd class="mt-1">{{ $edition->timezone }} · {{ $edition->default_currency }}</dd>
                    </div>
                </dl>

                @if ($edition->isForced())
                    <div class="mt-5 rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="status">
                        <p class="font-semibold">Phase manually forced to {{ $edition->forced_phase->label() }}</p>
                        <p class="mt-1">
                            By {{ $edition->forcedBy?->name ?? 'a deleted user' }}
                            on {{ $edition->forced_at?->copy()->setTimezone($edition->timezone)->format('j M Y, H:i') }} ({{ $edition->timezone }}).
                            The schedule would otherwise put it in <strong>{{ $scheduledPhase->label() }}</strong>.
                        </p>
                        <p class="mt-1">Reason: {{ $edition->forced_reason }}</p>
                    </div>
                @endif
            </x-admin::card>

            {{-- Timeline --}}
            <x-admin::card title="Phase timeline">
                <x-slot:actions>
                    @can('editions.update')
                        <a href="{{ route('admin.editions.timeline.edit', $edition) }}" class="text-sm text-accent hover:underline">Edit timeline</a>
                    @endcan
                </x-slot:actions>

                @if ($edition->phaseWindows->isEmpty())
                    <p class="text-sm text-gray-600">No phases scheduled — the edition stays in Draft.</p>
                @else
                    <ol class="space-y-3 text-sm">
                        @foreach ($edition->phaseWindows as $window)
                            <li @class([
                                'flex flex-wrap items-baseline justify-between gap-2 rounded-md border px-3 py-2',
                                'border-accent bg-red-50' => $window->phase === $edition->current_phase,
                                'border-gray-200' => $window->phase !== $edition->current_phase,
                            ])>
                                <span class="font-medium">{{ $window->phase->label() }}</span>
                                <span class="text-right">
                                    {{ $edition->toLocal($window->starts_at)->format('D j M Y, H:i') }}
                                    <span class="text-gray-500">({{ $edition->timezone }})</span>
                                    <x-admin::local-time :at="$window->starts_at" class="block text-xs" />
                                </span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-admin::card>
        </div>

        {{-- Actions --}}
        <div class="space-y-6">
            <x-admin::card title="Actions">
                <div class="space-y-3">
                    @can('categories.view')
                        <x-admin::button variant="secondary" class="w-full" :href="route('admin.editions.categories.index', $edition)">Categories</x-admin::button>
                        <x-admin::button variant="secondary" class="w-full" :href="route('admin.editions.prizes.index', $edition)">Prizes</x-admin::button>
                    @endcan
                    @can('editions.update')
                        <x-admin::button variant="secondary" class="w-full" :href="route('admin.editions.edit', $edition)">Edit details &amp; settings</x-admin::button>
                    @endcan

                    @can('editions.activate')
                        @unless ($edition->is_active)
                            <form method="POST" action="{{ route('admin.editions.activate', $edition) }}"
                                  data-confirm="Make this the active edition? The current active edition will be deactivated.">
                                @csrf
                                <x-admin::button class="w-full">Activate this edition</x-admin::button>
                            </form>
                        @endunless
                    @endcan

                    @can('editions.create')
                        <form method="POST" action="{{ route('admin.editions.clone', $edition) }}" class="space-y-2">
                            @csrf
                            <x-admin::checkbox name="copy_sponsors" label="Also copy sponsor tiers and sponsors" :checked="true" />
                            <x-admin::button variant="secondary" class="w-full">Clone to {{ $edition->year + 1 }}</x-admin::button>
                        </form>
                    @endcan

                    @can('editions.delete')
                        @unless ($edition->is_active)
                            <form method="POST" action="{{ route('admin.editions.destroy', $edition) }}"
                                  data-confirm="Delete this edition?">
                                @csrf
                                @method('DELETE')
                                <x-admin::button variant="danger" class="w-full">Delete</x-admin::button>
                            </form>
                        @endunless
                    @endcan
                </div>
            </x-admin::card>

            @can('editions.force-phase')
                <x-admin::card title="Force phase">
                    @if ($edition->isForced())
                        <form method="POST" action="{{ route('admin.editions.clear-phase', $edition) }}">
                            @csrf
                            @method('DELETE')
                            <p class="mb-3 text-sm text-gray-600">Return control to the schedule ({{ $scheduledPhase->label() }} right now).</p>
                            <x-admin::button class="w-full">Clear forced phase</x-admin::button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.editions.force-phase', $edition) }}" class="space-y-3">
                            @csrf
                            <p class="text-sm text-gray-600">Overrides the schedule until cleared. Use for emergencies such as extending a deadline at short notice.</p>
                            <x-admin::select
                                name="phase"
                                label="Phase"
                                :options="collect($phases)->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all()"
                                :value="$edition->current_phase->value"
                            />
                            <x-admin::input name="reason" label="Reason" required minlength="5" maxlength="500" />
                            <x-admin::button variant="danger" class="w-full">Force phase</x-admin::button>
                        </form>
                    @endif
                </x-admin::card>
            @endcan
        </div>
    </div>
@endsection
