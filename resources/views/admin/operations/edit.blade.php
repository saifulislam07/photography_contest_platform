@extends('admin::layouts.app')

@section('title', 'Operations')

@section('content')
    <p class="mb-6 max-w-3xl text-sm text-gray-500">Kill switches for busy nights and outages. Every change is written to the activity log. Steps for each situation are in <span class="font-mono text-xs">docs/runbook.md</span>.</p>

    @php($statusTone = ['ok' => 'green', 'degraded' => 'amber', 'down' => 'red'][$health['status']] ?? 'gray')

    <x-admin::card title="System health" description="The same checks the uptime monitor reads from /health. Critical checks (database, Redis) failing make /health return 503.">
        <x-slot:actions>
            <x-admin::badge :tone="$statusTone" class="uppercase">{{ $health['status'] }}</x-admin::badge>
        </x-slot:actions>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($health['checks'] as $name => $check)
                <div class="rounded-xl border border-line p-4">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-semibold">{{ \Illuminate\Support\Str::headline($name) }}</p>
                        <x-admin::badge :tone="$check['ok'] ? 'green' : ($check['critical'] ? 'red' : 'amber')">
                            {{ $check['ok'] ? 'OK' : 'Problem' }}@isset($check['ms']) · {{ $check['ms'] }} ms @endisset
                        </x-admin::badge>
                    </div>
                    <p class="mt-1 text-sm break-words text-gray-500">{{ $check['message'] }}</p>
                    @if (! empty($check['queues']))
                        <table class="mt-3 w-full text-xs">
                            <thead><tr class="text-left text-gray-500"><th class="py-1 font-medium">Queue</th><th class="py-1 text-right font-medium">Pending</th><th class="py-1 text-right font-medium">Oldest</th></tr></thead>
                            <tbody>
                                @foreach ($check['queues'] as $queue => $stats)
                                    <tr @class(['text-red-700' => $stats['lagSeconds'] > $stats['limitSeconds']])>
                                        <td class="py-0.5 font-mono">{{ $queue }}</td>
                                        <td class="py-0.5 text-right tabular-nums">{{ number_format($stats['pending']) }}</td>
                                        <td class="py-0.5 text-right tabular-nums" title="Limit {{ \App\Services\Operations\HealthCheck::duration($stats['limitSeconds']) }}">{{ \App\Services\Operations\HealthCheck::duration($stats['lagSeconds']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            @endforeach
        </div>
    </x-admin::card>

    @php($restore = $backups['restoreTest'])
    <x-admin::card title="Backups" description="Daily database backup at 01:30 UTC to the backup bucket, kept 30 days. Rehearse a restore with php artisan backup:restore-test (docs/runbook.md)." class="mt-6">
        <dl class="grid gap-4 text-sm sm:grid-cols-3">
            <div>
                <dt class="text-gray-500">Newest backup <span class="font-mono text-xs">({{ $backups['disk'] }})</span></dt>
                <dd class="mt-1 font-medium">
                    @if ($backups['newest'])
                        <x-admin::local-time :at="\Carbon\CarbonImmutable::parse($backups['newest']['date'])" /> · {{ $backups['newest']['megabytes'] }} MB
                        @if (\Carbon\CarbonImmutable::parse($backups['newest']['date'])->lt(now()->subDay()))
                            <x-admin::badge tone="red" class="ml-1">Older than a day</x-admin::badge>
                        @endif
                    @elseif ($backups['error'])
                        <span class="text-red-700">{{ $backups['error'] }}</span>
                    @else
                        <span class="text-amber-700">No backup yet</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-gray-500">Backups kept</dt>
                <dd class="mt-1 font-medium tabular-nums">{{ $backups['count'] }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">Last restore test</dt>
                <dd class="mt-1 font-medium">
                    @if ($restore)
                        <x-admin::badge :tone="$restore['ok'] ? 'green' : 'red'">{{ $restore['ok'] ? 'Passed' : 'Failed' }}</x-admin::badge>
                        <x-admin::local-time :at="\Carbon\CarbonImmutable::parse($restore['ranAt'])" />
                        @if ($restore['ok'])
                            <span class="block text-xs font-normal text-gray-500">{{ $restore['tables'] }} tables in {{ $restore['seconds'] }} s</span>
                        @else
                            <span class="block text-xs font-normal text-red-700">{{ implode(' ', $restore['problems']) }}</span>
                        @endif
                    @else
                        <span class="text-amber-700">Never run on this server</span>
                    @endif
                </dd>
            </div>
        </dl>
    </x-admin::card>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <form method="POST" action="{{ route('admin.operations.payments') }}"
              data-confirm="Change which payment methods entrants can choose at checkout?">
            @csrf
            @method('PUT')

            <x-admin::card title="Payment methods" description="Pause a method while its gateway is down. Entrants no longer see it at checkout; payments already started are still verified by callbacks and reconciliation.">
                @forelse ($gateways as $key => $gateway)
                    @php($paused = $settings->isPaused($key))
                    <label class="flex items-start justify-between gap-4 border-b border-line py-3 first:pt-0 last:border-0 last:pb-0">
                        <span>
                            <span class="block text-sm font-medium">{{ $gateway['label'] }}</span>
                            <span class="block font-mono text-xs text-gray-500">{{ $key }} · {{ implode(', ', $gateway['currencies']) }}</span>
                        </span>
                        <span class="flex items-center gap-2 text-sm">
                            <x-admin::badge :tone="$paused ? 'red' : 'green'">{{ $paused ? 'Paused' : 'Offered' }}</x-admin::badge>
                            <input type="checkbox" name="paused[]" value="{{ $key }}" @checked($paused) @cannot('operations.payments') disabled @endcannot
                                   class="size-4 rounded border-gray-300 accent-[var(--color-accent)]" aria-label="Pause {{ $gateway['label'] }}">
                        </span>
                    </label>
                @empty
                    <x-admin::empty title="No payment gateway is enabled" text="Gateways are switched on in the .env file (docs/payments.md)." />
                @endforelse
                <p class="mt-3 text-xs text-gray-500">Tick to pause. With every method for a currency paused, the cart tells entrants to try again soon and keeps their entries.</p>
            </x-admin::card>

            @can('operations.payments')
                @if ($gateways)
                    <x-admin::button class="mt-4">Save payment methods</x-admin::button>
                @endif
            @endcan
        </form>

        <form method="POST" action="{{ route('admin.operations.banner') }}">
            @csrf
            @method('PUT')

            <x-admin::card title="Site banner" description="A notice at the top of every public, entrant and judge page — a deadline extension, a payment outage, planned maintenance.">
                <div class="space-y-4">
                    <x-admin::checkbox name="banner_enabled" label="Show the banner" :checked="$settings->banner_enabled" />
                    <x-admin::textarea name="banner_message" label="Message" rows="2" maxlength="300" :value="$settings->banner_message" class="font-sans"
                        hint="Up to 300 characters. Shown as plain text." />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin::select name="banner_level" label="Style" :options="$levels" :value="$settings->banner_level"
                            hint="Critical banners cannot be closed by visitors." />
                        <x-admin::input name="banner_ends_at" label="Hide after (UTC)" type="datetime-local"
                            :value="$settings->banner_ends_at ? \Carbon\CarbonImmutable::parse($settings->banner_ends_at)->utc()->format('Y-m-d\TH:i') : null"
                            hint="Optional. Leave empty to show until switched off." />
                        <x-admin::input name="banner_link_url" label="Link" :value="$settings->banner_link_url" placeholder="/fees-and-deadlines or https://…" />
                        <x-admin::input name="banner_link_label" label="Link text" :value="$settings->banner_link_label" maxlength="60" placeholder="Read more" />
                    </div>
                    @if ($settings->banner_enabled && ! $settings->bannerVisible())
                        <p class="text-sm text-amber-700">Switched on but not showing: the message is empty or the end time has passed.</p>
                    @endif
                </div>
            </x-admin::card>

            @can('operations.banner')
                <x-admin::button class="mt-4">Save banner</x-admin::button>
            @endcan
        </form>
    </div>
@endsection
