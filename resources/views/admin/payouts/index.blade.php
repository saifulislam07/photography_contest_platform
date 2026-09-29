@extends('admin::layouts.app')

@section('title', 'Prize payouts')

@section('content')
    <div class="mb-6 flex flex-wrap gap-1 rounded-xl border border-line bg-white p-1 text-sm shadow-xs">
        <a href="{{ route('admin.payouts.index') }}" @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-ink text-white' => ! $status, 'text-gray-600 hover:bg-gray-100' => $status])>All</a>
        @foreach (\App\Enums\PayoutStatus::cases() as $case)
            <a href="{{ route('admin.payouts.index', ['status' => $case->value]) }}"
               @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-ink text-white' => $status === $case, 'text-gray-600 hover:bg-gray-100' => $status !== $case])>
                {{ $case->label() }} <span class="opacity-60">{{ $counts[$case->value] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    @if ($owed->isNotEmpty())
        <p class="mb-4 text-sm text-gray-600">Still to pay:
            @foreach ($owed as $currency => $amount)
                <strong>{{ (new \App\Data\Money((int) $amount, $currency))->format() }}</strong>@if (! $loop->last), @endif
            @endforeach
        </p>
    @endif

    <x-admin::card :flush="true">
        @if ($payouts->isEmpty())
            <x-admin::empty icon="money" title="No prize payouts" text="Payouts open for cash prizes when results are published." />
        @else
            <table class="text-sm">
                <thead><tr><th>Winner</th><th>Prize</th><th class="text-right">Amount</th><th>Method</th><th>Status</th><th class="text-right">Updated</th></tr></thead>
                <tbody>
                    @foreach ($payouts as $payout)
                        <tr>
                            <td>
                                @can('payouts.manage')
                                    <a href="{{ route('admin.payouts.show', $payout) }}" class="font-medium hover:text-accent">{{ $payout->user->name }}</a>
                                @else
                                    <span class="font-medium">{{ $payout->user->name }}</span>
                                @endcan
                                <span class="block text-xs text-gray-500">{{ $payout->user->email }} · {{ $payout->user->country }}</span>
                            </td>
                            <td>{{ $payout->award->prize->title }}<span class="block text-xs text-gray-500">{{ $payout->award->edition->name }} · <span class="font-mono">{{ $payout->award->entry->code }}</span></span></td>
                            <td class="text-right font-semibold tabular-nums">{{ $payout->money()->format() }}</td>
                            <td>{{ $payout->method?->label() ?? '—' }}</td>
                            <td>
                                <x-admin::badge :tone="$payout->status->tone()">{{ $payout->status->label() }}</x-admin::badge>
                                @if ($payout->reference)<span class="block font-mono text-xs text-gray-500">{{ $payout->reference }}</span>@endif
                            </td>
                            <td class="whitespace-nowrap text-right text-xs text-gray-500">{{ $payout->updated_at?->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($payouts->hasPages())<div class="border-t border-line px-5 py-3">{{ $payouts->links() }}</div>@endif
        @endif
    </x-admin::card>
@endsection
