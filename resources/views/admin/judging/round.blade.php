@extends('admin::layouts.app')

@section('title', $round->name)

@section('content')
    @include('admin::judging.partials.tabs')

    @php($status = $round->status)
    @php($maxLoad = max([1, ...$loads->values()->all()]))

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="flex flex-wrap items-center gap-2 text-xl font-semibold">
                {{ $round->name }} <x-admin::badge :tone="$status->tone()">{{ $status->label() }}</x-admin::badge>
            </h2>
            <p class="mt-1 text-sm text-gray-600">
                Round {{ $round->sequence }} · {{ $round->scopeLabel() }} · {{ $round->stage->label() }} ·
                {{ $round->method->label() }}@if ($round->method->usesScale()) {{ $round->scale_min }}–{{ $round->scale_max }}@endif ·
                {{ $round->judges_per_entry ? $round->judges_per_entry.' judges per entry' : 'every judge sees every entry' }}
            </p>
            <p class="mt-1 text-sm text-gray-500">
                {{ $previous ? 'Entries: advanced from “'.$previous->name.'”.' : 'Entries: submitted entries of '.$round->scopeLabel().'.' }}
                @if ($round->closes_at) Closes {{ $edition->toLocal($round->closes_at)->format('j M Y, H:i') }} ({{ $edition->timezone }}). @endif
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($round->status->value !== 'draft')
                <x-admin::button variant="secondary" icon="chart" :href="route('admin.editions.rounds.results', [$edition, $round])">Results</x-admin::button>
            @endif
        @can('judging.manage')
            <div class="flex flex-wrap gap-2">
                @if ($round->isEditable())
                    <x-admin::button variant="secondary" icon="pencil" :href="route('admin.editions.rounds.edit', [$edition, $round])">Edit</x-admin::button>
                    <form method="POST" action="{{ route('admin.editions.rounds.generate', [$edition, $round]) }}"
                          @if ($round->assignments_count) data-confirm="Replace the current assignments? The result is the same unless entries, judges or conflicts changed." @endif>
                        @csrf
                        <x-admin::button variant="secondary" icon="users">{{ $round->assignments_count ? 'Regenerate assignments' : 'Generate assignments' }}</x-admin::button>
                    </form>
                @endif
                @foreach ($status->allowedNext() as $next)
                    <form method="POST" action="{{ route('admin.editions.rounds.transition', [$edition, $round]) }}"
                          data-confirm="{{ match ($next->value) {
                              'open' => $status->value === 'draft' ? 'Open the round? Every assigned judge is emailed, and assignments can no longer change.' : 'Reopen the round for judging?',
                              'closed' => 'Close the round? Judges can no longer score.',
                              'finalized' => 'Finalise the round? This cannot be undone.',
                              default => 'Continue?',
                          } }}">
                        @csrf
                        <input type="hidden" name="status" value="{{ $next->value }}">
                        <x-admin::button :variant="$next->value === 'finalized' ? 'secondary' : 'primary'">{{ match ($next->value) { 'open' => $status->value === 'draft' ? 'Open round' : 'Reopen', 'closed' => 'Close round', 'finalized' => 'Finalise', default => ucfirst($next->value) } }}</x-admin::button>
                    </form>
                @endforeach
                @if ($round->isEditable())
                    <form method="POST" action="{{ route('admin.editions.rounds.destroy', [$edition, $round]) }}" data-confirm="Delete this draft round?">
                        @csrf
                        @method('DELETE')
                        <x-admin::button variant="danger-outline">Delete</x-admin::button>
                    </form>
                @endif
            </div>
        @endcan
        </div>
    </div>
    @error('status')<p class="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>@enderror
    @error('round')<p class="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>@enderror

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Entries in the round" :value="number_format($round->round_entries_count)" icon="photo" tone="blue" />
        <x-admin::stat label="Assignments" :value="number_format($round->assignments_count)" icon="users" tone="accent"
            :hint="$round->assignments_generated_at ? 'Generated '.$round->assignments_generated_at->diffForHumans() : 'Not generated yet'" />
        <x-admin::stat label="Judges per entry" :value="$coverage['min'] === $coverage['max'] ? (string) $coverage['max'] : $coverage['min'].'–'.$coverage['max']" icon="check" tone="green" />
        <x-admin::stat label="Entries without a judge" :value="number_format(max(0, $coverage['unassigned']))" icon="warning" :tone="$coverage['unassigned'] > 0 && $round->assignments_count ? 'amber' : 'gray'" />
    </div>

    <x-admin::card title="Load per judge" :flush="true" description="Loads in a round with judges per entry differ by at most one, unless conflicts get in the way.">
        @if ($judges->isEmpty())
            <x-admin::empty icon="users" title="No judges in this edition" />
        @else
            <table>
                <thead><tr><th>Judge</th><th class="w-1/2">Entries</th><th class="text-right">Count</th></tr></thead>
                <tbody>
                    @foreach ($judges as $judge)
                        @php($load = (int) ($loads[$judge->id] ?? 0))
                        <tr @class(['opacity-50' => ! $judge->is_active])>
                            <td>
                                {{ $judge->user->name }}
                                @if ($judge->is_chair)<x-admin::badge tone="violet">Chair</x-admin::badge>@endif
                                @unless ($judge->is_active)<x-admin::badge>Inactive</x-admin::badge>@endunless
                                @if ($judge->conflicts_count)<span class="block text-xs text-amber-700">{{ $judge->conflicts_count }} declared {{ \Illuminate\Support\Str::plural('conflict', $judge->conflicts_count) }}</span>@endif
                            </td>
                            <td><div class="h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full bg-accent/80" style="width: {{ $load / $maxLoad * 100 }}%"></div></div></td>
                            <td class="text-right tabular-nums">{{ number_format($load) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-admin::card>
@endsection
