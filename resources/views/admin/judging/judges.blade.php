@extends('admin::layouts.app')

@section('title', "Judges — {$edition->name}")

@section('content')
    @include('admin::judging.partials.tabs')

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <x-admin::card :flush="true">
                @if ($judges->isEmpty())
                    <x-admin::empty icon="users" title="No judges yet" text="Invite judges by email. They choose a password and set up two-factor authentication." />
                @else
                    <div class="overflow-x-auto">
                        <table>
                            <thead><tr><th>Judge</th><th>Public profile</th><th class="text-right">Assignments</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($judges as $judge)
                                    <tr>
                                        <td>
                                            <span class="font-medium">{{ $judge->user->name }}</span>
                                            @if ($judge->is_chair)<x-admin::badge tone="violet">Chair</x-admin::badge>@endif
                                            <span class="block text-xs text-gray-500">{{ $judge->user->email }}</span>
                                        </td>
                                        <td class="text-sm text-gray-600">{{ $judge->juryMember?->name ?? '—' }}</td>
                                        <td class="text-right tabular-nums">
                                            {{ number_format($judge->assignments_count) }}
                                            @if ($judge->conflicts_count)<span class="block text-xs text-amber-700">{{ $judge->conflicts_count }} {{ \Illuminate\Support\Str::plural('conflict', $judge->conflicts_count) }}</span>@endif
                                        </td>
                                        <td>
                                            @if (! $judge->is_active)
                                                <x-admin::badge>Inactive</x-admin::badge>
                                            @elseif ($judge->user->two_factor_confirmed_at)
                                                <x-admin::badge tone="green">Ready</x-admin::badge>
                                            @else
                                                <x-admin::badge tone="amber">Invited</x-admin::badge>
                                                <span class="block text-xs text-gray-500">{{ $judge->invited_at?->diffForHumans() }}</span>
                                            @endif
                                        </td>
                                        <td class="text-right">
                                            @can('judging.manage')
                                                <details class="relative inline-block text-left">
                                                    <summary class="cursor-pointer list-none rounded-md px-2 py-1 text-sm text-gray-600 hover:bg-gray-100">Edit</summary>
                                                    <form method="POST" action="{{ route('admin.editions.judges.update', [$edition, $judge]) }}"
                                                          class="absolute right-0 z-10 mt-1 w-64 space-y-3 rounded-lg border border-line bg-white p-4 text-left shadow-lg">
                                                        @csrf
                                                        @method('PUT')
                                                        <label class="block text-xs font-medium text-gray-700">Public profile
                                                            <select name="jury_member_id" class="mt-1 block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm">
                                                                <option value="">— none —</option>
                                                                @foreach ($profiles as $id => $profileName)
                                                                    <option value="{{ $id }}" @selected($judge->jury_member_id === $id)>{{ $profileName }}</option>
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_chair" value="0"><input type="checkbox" name="is_chair" value="1" @checked($judge->is_chair) class="rounded border-gray-300 text-accent"> Chair</label>
                                                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($judge->is_active) class="rounded border-gray-300 text-accent"> Active</label>
                                                        <x-admin::button size="sm">Save</x-admin::button>
                                                    </form>
                                                </details>
                                                <form method="POST" action="{{ route('admin.editions.judges.destroy', [$edition, $judge]) }}" class="inline"
                                                      data-confirm="Remove {{ $judge->user->name }} from this jury? Judges with assignments are deactivated instead.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="rounded-md px-2 py-1 text-sm text-red-600 hover:bg-red-50">Remove</button>
                                                </form>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin::card>
        </div>

        @can('judging.manage')
            <x-admin::card title="Invite a judge" description="Creates the account if needed (role: judge) and emails a link. Two-factor authentication is required.">
                <form method="POST" action="{{ route('admin.editions.judges.store', $edition) }}" class="space-y-4">
                    @csrf
                    <x-admin::input name="name" label="Name" required maxlength="255" />
                    <x-admin::input name="email" label="Email" type="email" required maxlength="255" />
                    <div>
                        <label for="jury_member_id" class="mb-1.5 block text-sm font-medium text-gray-800">Public jury profile (optional)</label>
                        <select id="jury_member_id" name="jury_member_id" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                            <option value="">— none —</option>
                            @foreach ($profiles as $id => $profileName)
                                <option value="{{ $id }}" @selected((int) old('jury_member_id') === $id)>{{ $profileName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-admin::checkbox name="is_chair" label="Chair of the jury" />
                    <x-admin::button icon="mail">Send invitation</x-admin::button>
                </form>
            </x-admin::card>
        @endcan
    </div>
@endsection
