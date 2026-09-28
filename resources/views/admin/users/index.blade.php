@extends('admin::layouts.app')

@section('title', 'Users')

@section('content')
    <form method="GET" class="mb-4 grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-5">
        <input name="q" value="{{ request('q') }}" placeholder="Name or email" class="rounded-lg border border-gray-300 px-3 py-2 text-sm lg:col-span-2" aria-label="Search">
        <select name="role" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Role">
            <option value="">All roles</option>
            @foreach ($roles as $role)
                <option value="{{ $role->value }}" @selected(request('role') === $role->value)>{{ $role->label() }}</option>
            @endforeach
        </select>
        <input name="country" value="{{ request('country') }}" maxlength="2" placeholder="Country (BD)" class="rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase" aria-label="Country">
        <x-admin::button variant="secondary">Filter</x-admin::button>
        <div class="flex flex-wrap gap-4 text-sm text-gray-700 lg:col-span-5">
            <label class="flex items-center gap-2"><input type="checkbox" name="entries" value="1" @checked(request('entries')) class="rounded border-gray-300 text-accent"> Has entries</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="paid" value="1" @checked(request('paid')) class="rounded border-gray-300 text-accent"> Has paid</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="blocked" value="1" @checked(request('blocked')) class="rounded border-gray-300 text-accent"> Blocked</label>
        </div>
    </form>

    <x-admin::card :flush="true">
        @if ($users->isEmpty())
            <x-admin::empty icon="users" title="No users match" />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th>User</th><th>Roles</th><th>Country</th><th class="text-right">Entries</th><th class="text-right">Joined</th></tr></thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.users.show', $user) }}" class="flex items-center gap-3">
                                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-gray-100 text-xs font-semibold text-gray-600">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium hover:text-accent">{{ $user->name }}</span>
                                            <span class="block truncate text-xs text-gray-500">{{ $user->email }}</span>
                                        </span>
                                    </a>
                                </td>
                                <td>
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($user->roles as $role)
                                            <x-admin::badge :tone="in_array($role->name, \App\Enums\Role::values(\App\Enums\Role::staff()), true) ? 'blue' : 'gray'">{{ \App\Enums\Role::tryFrom($role->name)?->label() ?? $role->name }}</x-admin::badge>
                                        @endforeach
                                        @if ($user->blocked_at)<x-admin::badge tone="red">Blocked</x-admin::badge>@endif
                                        @unless ($user->email_verified_at)<x-admin::badge tone="amber">Unverified</x-admin::badge>@endunless
                                    </div>
                                </td>
                                <td class="text-gray-600">{{ $user->country ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ $user->submitted_count }} <span class="text-gray-400">/ {{ $user->entries_count }}</span></td>
                                <td class="whitespace-nowrap text-right text-xs text-gray-500">{{ $user->created_at?->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line px-5 py-3">{{ $users->links() }}</div>
        @endif
    </x-admin::card>
@endsection
