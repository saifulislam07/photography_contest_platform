@extends('admin::layouts.app')

@section('title', $user->name)

@section('content')
    @php($me = auth()->user())
    @php($staffRoles = \App\Enums\Role::values(\App\Enums\Role::staff()))

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-4">
            <span class="grid size-14 place-items-center rounded-full bg-gray-100 text-lg font-semibold text-gray-600">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <div>
                <a href="{{ route('admin.users.index') }}" class="text-sm text-gray-500 hover:text-ink">← Users</a>
                <h2 class="text-xl font-semibold">{{ $user->name }}</h2>
                <p class="flex flex-wrap items-center gap-2 text-sm text-gray-600">
                    {{ $user->email }}
                    @if ($user->email_verified_at)
                        <x-admin::badge tone="green">Verified</x-admin::badge>
                    @else
                        <x-admin::badge tone="amber">Unverified</x-admin::badge>
                    @endif
                    @if ($user->two_factor_confirmed_at)<x-admin::badge tone="blue">2FA</x-admin::badge>@endif
                    @if ($user->blocked_at)<x-admin::badge tone="red">Blocked</x-admin::badge>@endif
                </p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if (! $user->email_verified_at && $me->can('users.update'))
                <form method="POST" action="{{ route('admin.users.verification', $user) }}">
                    @csrf
                    <x-admin::button variant="secondary" icon="mail">Resend verification</x-admin::button>
                </form>
            @endif
            @if ($canImpersonate && $me->can('users.impersonate'))
                <form method="POST" action="{{ route('admin.users.impersonate', $user) }}"
                      data-confirm="Browse the site as {{ $user->name }}? This is logged. Use the banner at the top to come back."
                      data-confirm-button="Log in as {{ $user->name }}">
                    @csrf
                    <x-admin::button icon="eye">Log in as user</x-admin::button>
                </form>
            @endif
        </div>
    </div>

    @if ($user->blocked_at)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            Blocked {{ $user->blocked_at->diffForHumans() }}: {{ $user->blocked_reason }}
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-admin::card title="Entries" :flush="true">
                @if ($entries->isEmpty())
                    <x-admin::empty icon="photo" title="No entries" />
                @else
                    <div class="overflow-x-auto">
                        <table>
                            <thead><tr><th>Entry</th><th>Edition / category</th><th>Status</th><th class="text-right">Updated</th></tr></thead>
                            <tbody>
                                @foreach ($entries as $entry)
                                    <tr>
                                        <td>
                                            @can('entries.view')
                                                <a href="{{ route('admin.entries.show', $entry) }}" class="font-mono text-sm font-semibold hover:text-accent">{{ $entry->code }}</a>
                                            @else
                                                <span class="font-mono text-sm">{{ $entry->code }}</span>
                                            @endcan
                                            <span class="block text-xs text-gray-500">{{ $entry->title ?: 'Untitled' }}</span>
                                        </td>
                                        <td class="text-sm text-gray-700">{{ $entry->edition->year }} · {{ $entry->category->name }}</td>
                                        <td><x-admin::badge :tone="$entry->status->tone()">{{ $entry->status->label() }}</x-admin::badge></td>
                                        <td class="whitespace-nowrap text-right text-xs text-gray-500">{{ $entry->updated_at?->diffForHumans() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin::card>

            <x-admin::card title="Orders" :flush="true">
                @if ($orders->isEmpty())
                    <x-admin::empty icon="money" title="No orders" />
                @else
                    <table>
                        <thead><tr><th>Order</th><th>Status</th><th class="text-right">Entries</th><th class="text-right">Total</th><th class="text-right">Date</th></tr></thead>
                        <tbody>
                            @foreach ($orders as $order)
                                <tr>
                                    <td>
                                        @can('orders.view')
                                            <a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-semibold hover:text-accent">{{ $order->number }}</a>
                                        @else
                                            <span class="font-mono">{{ $order->number }}</span>
                                        @endcan
                                    </td>
                                    <td class="text-sm">{{ $order->status->label() }}</td>
                                    <td class="text-right tabular-nums">{{ $order->items_count }}</td>
                                    <td class="text-right tabular-nums">{{ $order->totalMoney()->format() }}</td>
                                    <td class="whitespace-nowrap text-right text-xs text-gray-500">{{ $order->created_at?->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-admin::card>

            <x-admin::card title="Emails sent" :flush="true">
                @if ($emails->isEmpty())
                    <x-admin::empty icon="mail" title="No emails logged" />
                @else
                    <table>
                        <thead><tr><th>Subject</th><th>Status</th><th class="text-right">When</th></tr></thead>
                        <tbody>
                            @foreach ($emails as $log)
                                <tr>
                                    <td class="max-w-md"><span class="block truncate">{{ $log->subject }}</span><span class="font-mono text-xs text-gray-500">{{ $log->template_key }}</span></td>
                                    <td><x-admin::badge :tone="$log->status->tone()">{{ $log->status->label() }}</x-admin::badge></td>
                                    <td class="whitespace-nowrap text-right text-xs text-gray-500">{{ $log->created_at?->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-admin::card>

            <x-admin::card title="Activity" :flush="true">
                @forelse ($activity as $item)
                    <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0">
                        <p>{{ $item->description }}</p>
                        <p class="text-xs text-gray-500">{{ $item->causer?->name ?? 'System' }} · {{ $item->log_name }} · {{ $item->created_at?->diffForHumans() }}
                            @if ($item->properties['impersonator_id'] ?? null) · <span class="text-amber-700">while impersonated</span> @endif
                        </p>
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">Nothing logged yet.</p>
                @endforelse
            </x-admin::card>
        </div>

        <div class="space-y-6">
            <x-admin::card title="Profile">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Display name</dt><dd>{{ $user->profile?->display_name ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Country / city</dt><dd>{{ $user->country ?? '—' }}{{ $user->profile?->city ? ' · '.$user->profile->city : '' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Phone</dt><dd>{{ $user->profile?->phone ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Date of birth</dt><dd>{{ $user->profile?->date_of_birth?->toDateString() ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Joined</dt><dd>{{ $user->created_at?->toDateString() }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Notifications</dt>
                        <dd class="text-right">{{ collect($user->notificationPreferences())->filter()->keys()->implode(', ') ?: 'none' }}</dd></div>
                </dl>
            </x-admin::card>

            <x-admin::card title="Roles" :description="$me->isSuperAdmin() ? null : 'Staff roles can only be changed by a super-admin.'">
                @can('users.assign-roles')
                    <form method="POST" action="{{ route('admin.users.roles', $user) }}" class="space-y-2">
                        @csrf
                        @method('PUT')
                        @foreach ($roles as $role)
                            @php($isStaffRole = in_array($role->value, $staffRoles, true))
                            <label @class(['flex items-center gap-2 text-sm', 'opacity-50' => $isStaffRole && ! $me->isSuperAdmin()])>
                                <input type="checkbox" name="roles[]" value="{{ $role->value }}" @checked($user->hasRole($role->value))
                                       @disabled($isStaffRole && ! $me->isSuperAdmin()) class="rounded border-gray-300 text-accent">
                                {{ $role->label() }}
                                @if ($isStaffRole)<span class="text-xs text-gray-400">staff</span>@endif
                            </label>
                            @if ($isStaffRole && ! $me->isSuperAdmin() && $user->hasRole($role->value))
                                <input type="hidden" name="roles[]" value="{{ $role->value }}">
                            @endif
                        @endforeach
                        @error('roles')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        <x-admin::button size="sm" class="mt-2">Save roles</x-admin::button>
                    </form>
                @else
                    <div class="flex flex-wrap gap-1">
                        @forelse ($user->roles as $role)
                            <x-admin::badge>{{ \App\Enums\Role::tryFrom($role->name)?->label() ?? $role->name }}</x-admin::badge>
                        @empty
                            <p class="text-sm text-gray-500">No roles.</p>
                        @endforelse
                    </div>
                @endcan
            </x-admin::card>

            @can('users.block')
                @if (! $user->is($me) && ! $user->isSuperAdmin() && (! $user->isStaff() || $me->isSuperAdmin()))
                    <x-admin::card :title="$user->blocked_at ? 'Unblock' : 'Block account'">
                        @if ($user->blocked_at)
                            <form method="POST" action="{{ route('admin.users.unblock', $user) }}" data-confirm="Let {{ $user->email }} sign in again?">
                                @csrf
                                @method('DELETE')
                                <x-admin::button variant="secondary">Unblock</x-admin::button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.users.block', $user) }}" class="space-y-3"
                                  data-confirm="Block {{ $user->email }}? They are signed out and cannot log in." data-confirm-button="Block">
                                @csrf
                                <x-admin::textarea name="reason" label="Reason (internal)" rows="2" class="font-sans" required maxlength="500" />
                                <x-admin::button variant="danger-outline">Block account</x-admin::button>
                            </form>
                        @endif
                    </x-admin::card>
                @endif
            @endcan
        </div>
    </div>
@endsection
