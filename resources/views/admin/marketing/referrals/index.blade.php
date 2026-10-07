@extends('admin::layouts.app')

@section('title', 'Referrals')

@section('content')
    @include('admin::marketing.partials.tabs')

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        <div class="grid gap-4 sm:grid-cols-2 xl:col-span-2">
            @foreach (\App\Enums\ReferralStatus::cases() as $case)
                <a href="{{ route('admin.referrals.index', ['status' => $case->value]) }}" @class(['rounded-xl border bg-white p-5 shadow-xs transition hover:border-gray-300', 'border-accent' => $status === $case, 'border-line' => $status !== $case])>
                    <p class="text-sm text-gray-500">{{ $case->label() }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">{{ number_format((int) ($counts[$case->value] ?? 0)) }}</p>
                </a>
            @endforeach
        </div>

        <x-admin::card title="Programme">
            @can('marketing.manage')
                <form method="POST" action="{{ route('admin.referrals.settings') }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <x-admin::checkbox name="referrals_enabled" label="Referral links are active" :checked="$settings->referrals_enabled" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-admin::input name="referred_discount_percent" label="New account discount (%)" type="number" min="1" max="50" :value="$settings->referred_discount_percent" />
                        <x-admin::input name="referrer_reward_percent" label="Referrer reward (%)" type="number" min="1" max="100" :value="$settings->referrer_reward_percent" />
                    </div>
                    <x-admin::input name="reward_valid_days" label="Codes valid for (days)" type="number" min="7" max="730" :value="$settings->reward_valid_days" />
                    <p class="text-xs text-gray-500">Both are personal, single-use codes for the active edition. The reward is given when the new account's first order is paid with real money.</p>
                    <x-admin::button size="sm" icon="check">Save</x-admin::button>
                </form>
            @else
                <p class="text-sm text-gray-600">{{ $settings->referred_discount_percent }}% for new accounts, {{ $settings->referrer_reward_percent }}% reward, valid {{ $settings->reward_valid_days }} days.</p>
            @endcan
        </x-admin::card>
    </div>

    <x-admin::card :flush="true">
        @if ($referrals->isEmpty())
            <x-admin::empty icon="users" title="No referrals {{ $status ? 'with this status' : 'yet' }}" />
        @else
            <div class="overflow-x-auto">
                <table class="text-sm">
                    <thead><tr><th>New account</th><th>Referred by</th><th>Status</th><th>Codes</th><th>Signed up</th><th>Paid</th></tr></thead>
                    <tbody>
                        @foreach ($referrals as $referral)
                            <tr>
                                <td><span class="block font-medium">{{ $referral->referred->name }}</span><span class="text-xs text-gray-500">{{ $referral->referred->email }}</span></td>
                                <td>
                                    <span class="block">{{ $referral->referrer->name }}</span>
                                    <span class="text-xs text-gray-500">{{ $referral->ambassador ? 'Ambassador page /a/'.$referral->ambassador->code : $referral->referrer->email }}</span>
                                </td>
                                <td class="whitespace-nowrap">
                                    <x-admin::badge :tone="$referral->status->tone()">{{ $referral->status->label() }}</x-admin::badge>
                                    @if ($referral->blocked_reason)<span class="mt-1 block text-xs text-gray-500">{{ \App\Services\Marketing\SelfReferralCheck::label($referral->blocked_reason) }}</span>@endif
                                </td>
                                <td class="font-mono text-xs whitespace-nowrap text-gray-600">
                                    {{ $referral->discountCoupon?->code ?? '—' }}
                                    @if ($referral->rewardCoupon)<span class="block">→ {{ $referral->rewardCoupon->code }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap"><x-admin::local-time :at="$referral->created_at" /></td>
                                <td class="whitespace-nowrap">@if ($referral->paid_at)<x-admin::local-time :at="$referral->paid_at" />@else — @endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line p-4">{{ $referrals->links() }}</div>
        @endif
    </x-admin::card>
@endsection
