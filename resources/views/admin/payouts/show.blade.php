@extends('admin::layouts.app')

@section('title', 'Payout — '.$payout->user->name)

@section('content')
    <div class="mb-6">
        <a href="{{ route('admin.payouts.index') }}" class="text-sm text-gray-500 hover:text-ink">← Prize payouts</a>
        <h2 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-semibold">
            {{ $payout->money()->format() }} to {{ $payout->user->name }}
            <x-admin::badge :tone="$payout->status->tone()">{{ $payout->status->label() }}</x-admin::badge>
        </h2>
        <p class="mt-1 text-sm text-gray-600">
            {{ $payout->award->prize->title }} · {{ $payout->award->edition->name }} ·
            <a href="{{ route('admin.entries.show', $payout->award->entry) }}" class="font-mono hover:text-accent">{{ $payout->award->entry->code }}</a>
            “{{ $payout->award->entry->title ?: 'Untitled' }}”
        </p>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-admin::card title="Payment details" description="Stored encrypted. Opening this page is recorded in the log.">
                @if ($payout->details === null)
                    <p class="text-sm text-gray-500">The winner has not sent their details yet. They were emailed a link when the results were published.</p>
                @else
                    <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-gray-500">Method</dt><dd class="font-medium">{{ $payout->method?->label() }}</dd></div>
                        @foreach ($fields as $key => [$label])
                            @if (filled($payout->details[$key] ?? null))
                                <div @class(['sm:col-span-2' => $key === 'instructions' || $key === 'bank_address'])>
                                    <dt class="text-gray-500">{{ $label }}</dt>
                                    <dd class="whitespace-pre-line break-words font-mono">{{ $payout->details[$key] }}</dd>
                                </div>
                            @endif
                        @endforeach
                        <div><dt class="text-gray-500">Sent</dt><dd>{{ $payout->details_submitted_at?->diffForHumans() }}</dd></div>
                    </dl>
                @endif
            </x-admin::card>

            <x-admin::card title="History" :flush="true">
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse ($history as $activity)
                        <li class="flex justify-between gap-3 px-5 py-2.5">
                            <span>{{ $activity->description }} <span class="text-gray-500">— {{ $activity->causer?->name ?? 'system' }}</span></span>
                            <span class="shrink-0 text-xs text-gray-500">{{ $activity->created_at?->diffForHumans() }}</span>
                        </li>
                    @empty
                        <li class="px-5 py-4 text-gray-500">Nothing yet.</li>
                    @endforelse
                </ul>
            </x-admin::card>
        </div>

        <x-admin::card title="Update">
            <form method="POST" action="{{ route('admin.payouts.update', $payout) }}" class="space-y-4" data-confirm="Update this payout? The winner is emailed when the status changes.">
                @csrf @method('PUT')
                <x-admin::select name="status" label="Status" :value="$payout->status->value"
                    :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" />
                <x-admin::input name="reference" label="Transfer reference" :value="old('reference', $payout->reference)" maxlength="190" hint="Required when marking as paid." />
                <x-admin::textarea name="notes" label="Notes (a failure note is sent to the winner)" rows="3" class="font-sans" :value="old('notes', $payout->notes)" />
                <x-admin::button>Save</x-admin::button>
                @if ($payout->paid_at)<p class="text-xs text-gray-500">Paid {{ $payout->paid_at->format('j M Y, H:i') }} UTC</p>@endif
            </form>
        </x-admin::card>
    </div>
@endsection
