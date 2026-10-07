@extends('admin::layouts.app')

@section('title', $campaign->name)

@section('content')
    @include('admin::marketing.partials.tabs')

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-sm text-gray-500"><a href="{{ route('admin.campaigns.index') }}" class="hover:underline">&larr; All campaigns</a></p>
            <h2 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold">{{ $campaign->name }} <x-admin::badge :tone="$campaign->status->tone()">{{ $campaign->status->label() }}</x-admin::badge></h2>
            <p class="mt-1 text-sm text-gray-500">
                {{ $campaign->segment->label() }}
                @if ($campaign->segment_options['countries'] ?? false) · {{ collect($campaign->segment_options['countries'])->map(fn ($c) => config('countries')[$c] ?? $c)->implode(', ') }}@endif
                @if ($categoryNames->isNotEmpty()) · {{ $categoryNames->implode(', ') }}@endif
            </p>
        </div>
        @can('marketing.manage')
            @if ($campaign->status->isEditable())
                <div class="flex flex-wrap gap-2">
                    <x-admin::button variant="secondary" size="sm" icon="pencil" :href="route('admin.campaigns.edit', $campaign)">Edit</x-admin::button>
                    <form method="POST" action="{{ route('admin.campaigns.test', $campaign) }}">
                        @csrf
                        <x-admin::button variant="secondary" size="sm" icon="mail">Send me a test</x-admin::button>
                    </form>
                </div>
            @endif
        @endcan
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-admin::stat label="Recipients" :value="number_format($reachable ?? $stats['recipients'])" icon="users" tone="blue" :hint="$reachable !== null ? 'if sent now (of '.number_format($candidates).' in the segment)' : 'after opt-outs and suppression'" />
        <x-admin::stat label="Sent" :value="number_format($stats['sent'])" icon="check" tone="green" />
        <x-admin::stat label="Bounced" :value="number_format($stats['bounced'])" icon="warning" tone="red" />
        <x-admin::stat label="Skipped at sending" :value="number_format($stats['skipped'])" icon="close" tone="gray" hint="Opted out or suppressed meanwhile" />
        <x-admin::stat label="Unsubscribed" :value="number_format($stats['unsubscribed'])" icon="logout" tone="amber" hint="Through this campaign’s link" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-admin::card title="Preview" :flush="true" class="xl:col-span-2">
            <div class="border-b border-line px-5 py-3 text-sm"><span class="text-gray-500">Subject:</span> <span class="font-medium">{{ $previewSubject }}</span></div>
            <iframe srcdoc="{{ $previewHtml }}" sandbox title="Email preview" class="h-[38rem] w-full bg-white"></iframe>
        </x-admin::card>

        <div class="space-y-6">
            @can('marketing.manage')
                @if ($campaign->status->isEditable())
                    <x-admin::card title="Send">
                        @if ($campaign->status === \App\Enums\CampaignStatus::Scheduled)
                            <p class="mb-4 text-sm text-gray-600">Scheduled for <x-admin::local-time :at="$campaign->scheduled_at" />. It starts on its own.</p>
                        @endif
                        @if (($reachable ?? 0) === 0)
                            <p class="text-sm text-amber-700">Nobody in this segment can receive marketing email right now.</p>
                        @else
                            <form method="POST" action="{{ route('admin.campaigns.schedule', $campaign) }}" class="space-y-3"
                                  data-confirm="Send this campaign to {{ number_format($reachable) }} {{ \Illuminate\Support\Str::plural('recipient', $reachable) }}?">
                                @csrf
                                <label class="flex items-center gap-2 text-sm"><input type="radio" name="when" value="now" checked class="accent-[var(--color-accent)]"> Send now</label>
                                <label class="flex items-center gap-2 text-sm"><input type="radio" name="when" value="later" class="accent-[var(--color-accent)]"> Send at</label>
                                <input type="datetime-local" name="scheduled_at" aria-label="Send at ({{ $timezone }})" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                <p class="text-xs text-gray-500">Time in {{ $timezone }}. Sending is paced by the mail queue.</p>
                                @error('schedule')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                                @error('scheduled_at')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                                <x-admin::button size="sm" icon="mail">Schedule</x-admin::button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('admin.campaigns.cancel', $campaign) }}" class="mt-4 border-t border-line pt-4" data-confirm="Cancel this campaign?">
                            @csrf
                            <x-admin::button size="sm" variant="secondary">Cancel campaign</x-admin::button>
                        </form>
                        @if ($campaign->status === \App\Enums\CampaignStatus::Draft)
                            <form method="POST" action="{{ route('admin.campaigns.destroy', $campaign) }}" class="mt-2" data-confirm="Delete this draft?">
                                @csrf
                                @method('DELETE')
                                <x-admin::button size="sm" variant="ghost" icon="trash">Delete draft</x-admin::button>
                            </form>
                        @endif
                    </x-admin::card>
                @endif
            @endcan

            <x-admin::card title="Timeline">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Created</dt><dd><x-admin::local-time :at="$campaign->created_at" />@if ($campaign->creator) · {{ $campaign->creator->name }}@endif</dd></div>
                    @if ($campaign->started_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Started</dt><dd><x-admin::local-time :at="$campaign->started_at" /></dd></div>@endif
                    @if ($campaign->finished_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">All queued</dt><dd><x-admin::local-time :at="$campaign->finished_at" /></dd></div>@endif
                </dl>
                <p class="mt-3 text-xs text-gray-500">Open tracking is not used: no tracking pixel is added to campaign emails.</p>
            </x-admin::card>
        </div>
    </div>
@endsection
