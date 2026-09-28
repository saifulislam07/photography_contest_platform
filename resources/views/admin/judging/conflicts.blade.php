@extends('admin::layouts.app')

@section('title', "Conflicts of interest — {$edition->name}")

@section('content')
    @include('admin::judging.partials.tabs')

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <x-admin::card title="Declared conflicts" :flush="true" description="A judge is never assigned a conflicted entry. Declaring one removes the judge from open and draft rounds and hands the entry to another judge where rounds use judges per entry. Judges' own entries are always excluded.">
                @if ($conflicts->isEmpty())
                    <x-admin::empty icon="check" title="No conflicts declared" />
                @else
                    <table>
                        <thead><tr><th>Judge</th><th>Excluded</th><th>Reason</th><th>Declared</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($conflicts as $conflict)
                                <tr>
                                    <td class="font-medium">{{ $conflict->judge->user->name }}</td>
                                    <td>
                                        @if ($conflict->entrant)
                                            All entries of {{ $conflict->entrant->name }}<span class="block text-xs text-gray-500">{{ $conflict->entrant->email }}</span>
                                        @endif
                                        @if ($conflict->entry)
                                            Entry <a href="{{ route('admin.entries.show', $conflict->entry) }}" class="font-mono hover:text-accent">{{ $conflict->entry->code }}</a>
                                        @endif
                                    </td>
                                    <td class="max-w-xs text-sm text-gray-600">{{ $conflict->reason }}</td>
                                    <td class="text-xs text-gray-500">by {{ $conflict->declared_by }}@if ($conflict->declaredBy) ({{ $conflict->declaredBy->name }})@endif<span class="block">{{ $conflict->created_at?->diffForHumans() }}</span></td>
                                    <td class="text-right">
                                        @can('judging.manage')
                                            <form method="POST" action="{{ route('admin.editions.conflicts.destroy', [$edition, $conflict]) }}" data-confirm="Remove this conflict?">
                                                @csrf
                                                @method('DELETE')
                                                <x-admin::button variant="ghost" size="sm">Remove</x-admin::button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-admin::card>
        </div>

        @can('judging.manage')
            <x-admin::card title="Declare a conflict">
                <form method="POST" action="{{ route('admin.editions.conflicts.store', $edition) }}" class="space-y-4">
                    @csrf
                    <div>
                        <label for="judge_id" class="mb-1.5 block text-sm font-medium text-gray-800">Judge</label>
                        <select id="judge_id" name="judge_id" required class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                            @foreach ($judges as $judge)
                                <option value="{{ $judge->id }}" @selected((int) old('judge_id') === $judge->id)>{{ $judge->user->name }}</option>
                            @endforeach
                        </select>
                        @error('judge_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <x-admin::input name="entrant_email" label="Entrant's email (all their entries)" type="email" />
                    <x-admin::input name="entry_code" label="…or one entry code" placeholder="E27-XXXXXX" />
                    <x-admin::textarea name="reason" label="Reason" rows="2" class="font-sans" required maxlength="500" />
                    @error('entrant')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    <x-admin::button>Save conflict</x-admin::button>
                </form>
            </x-admin::card>
        @endcan
    </div>
@endsection
