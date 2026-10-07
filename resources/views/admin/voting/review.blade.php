@extends('admin::layouts.app')

@section('title', 'Fraud review — '.$round->title())

@section('content')
    @include('admin::results.partials.tabs')
    @include('admin::voting.partials.round-nav')

    @php($short = fn ($hash) => \App\Models\PublicVote::shortHash($hash))
    @php($local = fn ($at) => $at ? $edition->toLocal(\Illuminate\Support\Carbon::parse($at))->format('j M, H:i') : '—')

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        <x-admin::card title="Why votes are flagged" :flush="true" class="xl:col-span-1">
            <ul class="divide-y divide-gray-100">
                @foreach (\App\Enums\VoteFlag::cases() as $case)
                    <li>
                        <a href="{{ route('admin.editions.voting.review', [$edition, $round, 'flag' => $case->value]) }}" @class(['flex items-start gap-3 px-5 py-3 hover:bg-gray-50', 'bg-accent/5' => $flag === $case])>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium">{{ $case->label() }}</span>
                                <span class="block text-xs text-gray-500">{{ $case->description() }}</span>
                            </span>
                            <x-admin::badge :tone="($flagCounts[$case->value] ?? 0) > 0 ? $case->tone() : 'gray'">{{ number_format($flagCounts[$case->value] ?? 0) }}</x-admin::badge>
                        </a>
                    </li>
                @endforeach
            </ul>
            @can('voting.manage')
                <form method="POST" action="{{ route('admin.editions.voting.scan', [$edition, $round]) }}" class="border-t border-line px-5 py-3">
                    @csrf
                    <x-admin::button variant="secondary" size="sm" icon="signal">Scan again</x-admin::button>
                    <span class="ml-2 text-xs text-gray-500">Last scan: {{ $round->scanned_at ? $edition->toLocal($round->scanned_at)->format('j M, H:i') : 'never' }}</span>
                </form>
            @endcan
        </x-admin::card>

        <x-admin::card title="Largest clusters" :flush="true" class="xl:col-span-2" description="Flagged votes waiting for review, grouped. Hashes are salted per vote — they link votes, not people.">
            @if (empty($clusters['ip']) && empty($clusters['subnet']) && empty($clusters['burst']))
                <p class="px-5 py-4 text-sm text-gray-500">No clusters — nothing suspicious right now.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="text-sm">
                        <thead><tr><th>Group</th><th class="text-right">Votes</th><th class="text-right">Voters</th><th>Between</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($clusters['ip'] as $cluster)
                                <tr>
                                    <td><x-admin::badge tone="red">IP</x-admin::badge> <code class="text-xs">{{ $short($cluster->hash) }}</code> <span class="text-xs text-gray-500">· {{ $cluster->entries }} {{ \Illuminate\Support\Str::plural('entry', $cluster->entries) }}</span></td>
                                    <td class="text-right tabular-nums">{{ number_format($cluster->votes) }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($cluster->voters) }}</td>
                                    <td class="whitespace-nowrap text-gray-500">{{ $local($cluster->first_at) }} – {{ $local($cluster->last_at) }}</td>
                                    <td class="text-right"><a href="{{ route('admin.editions.voting.review', [$edition, $round, 'status' => 'all', 'ip' => $cluster->hash]) }}" class="text-accent hover:underline">Show</a></td>
                                </tr>
                            @endforeach
                            @foreach ($clusters['subnet'] as $cluster)
                                <tr>
                                    <td><x-admin::badge tone="amber">Network</x-admin::badge> <code class="text-xs">{{ $short($cluster->hash) }}</code> <span class="text-xs text-gray-500">· {{ $cluster->entries }} {{ \Illuminate\Support\Str::plural('entry', $cluster->entries) }}</span></td>
                                    <td class="text-right tabular-nums">{{ number_format($cluster->votes) }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($cluster->voters) }}</td>
                                    <td class="whitespace-nowrap text-gray-500">{{ $local($cluster->first_at) }} – {{ $local($cluster->last_at) }}</td>
                                    <td class="text-right"><a href="{{ route('admin.editions.voting.review', [$edition, $round, 'status' => 'all', 'subnet' => $cluster->hash]) }}" class="text-accent hover:underline">Show</a></td>
                                </tr>
                            @endforeach
                            @foreach ($clusters['burst'] as $cluster)
                                <tr>
                                    <td><x-admin::badge tone="red">Burst</x-admin::badge> {{ $cluster->code }} <span class="text-xs text-gray-500">“{{ \Illuminate\Support\Str::limit($cluster->title ?: 'Untitled', 30) }}”</span></td>
                                    <td class="text-right tabular-nums">{{ number_format($cluster->votes) }}</td>
                                    <td class="text-right tabular-nums text-gray-400">—</td>
                                    <td class="whitespace-nowrap text-gray-500">{{ $local($cluster->first_at) }} – {{ $local($cluster->last_at) }}</td>
                                    <td class="text-right"><a href="{{ route('admin.editions.voting.review', [$edition, $round, 'flag' => 'burst']) }}" class="text-accent hover:underline">Show</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin::card>
    </div>

    {{-- Filters --}}
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        @foreach ($statuses as $key => $statusLabel)
            <a href="{{ route('admin.editions.voting.review', [$edition, $round, 'status' => $key, 'flag' => $flag?->value, ...$filters]) }}"
               @class(['rounded-full px-3 py-1 font-medium', 'bg-ink text-white' => $status === $key, 'bg-white text-gray-600 ring-1 ring-line hover:text-ink' => $status !== $key])>{{ $statusLabel }}</a>
        @endforeach
        @if ($flag || $filters)
            <span class="ml-2 text-gray-500">
                Filtered: {{ $flag?->label() }} @foreach ($filters as $kind => $hash){{ $kind === 'ip' ? 'IP' : 'network' }} {{ $short($hash) }} @endforeach
                · <a href="{{ route('admin.editions.voting.review', [$edition, $round, 'status' => $status]) }}" class="text-accent hover:underline">clear</a>
            </span>
        @endif
    </div>

    <form method="POST" id="vote-selection">
        @csrf
        <x-admin::card :flush="true">
            @if ($votes->isEmpty())
                <x-admin::empty icon="check" title="Nothing here" :text="$status === 'flagged' ? 'No flagged vote is waiting for review.' : 'No votes match these filters.'" />
            @else
                <div class="overflow-x-auto">
                    <table class="text-sm">
                        <thead>
                            <tr>
                                <th class="w-10"><input type="checkbox" class="size-4 rounded border-gray-300" aria-label="Select all on this page" data-select-all></th>
                                <th>Entry</th><th>Flags</th><th>Email domain</th><th>IP · network · browser</th><th>Confirmed</th><th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($votes as $vote)
                                <tr>
                                    <td><input type="checkbox" name="votes[]" value="{{ $vote->id }}" class="size-4 rounded border-gray-300" aria-label="Select vote {{ $vote->id }}"></td>
                                    <td>
                                        <span class="block font-medium">{{ $vote->entry->code }}</span>
                                        <span class="text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($vote->entry->title ?: 'Untitled', 28) }} · {{ $vote->category->name }}</span>
                                    </td>
                                    <td>
                                        <span class="flex flex-wrap gap-1">
                                            @forelse ($vote->flagCases() as $case)
                                                <x-admin::badge :tone="$case->tone()">{{ $case->label() }}</x-admin::badge>
                                            @empty
                                                <span class="text-gray-400">—</span>
                                            @endforelse
                                        </span>
                                    </td>
                                    <td class="text-gray-600">{{ $vote->email_domain }}</td>
                                    <td class="font-mono text-xs whitespace-nowrap text-gray-500">
                                        <a href="{{ route('admin.editions.voting.review', [$edition, $round, 'status' => 'all', 'ip' => $vote->ip_hash]) }}" class="hover:text-accent" title="All votes from this IP">{{ $short($vote->ip_hash) }}</a>
                                        · <a href="{{ route('admin.editions.voting.review', [$edition, $round, 'status' => 'all', 'subnet' => $vote->subnet_hash]) }}" class="hover:text-accent" title="All votes from this network">{{ $short($vote->subnet_hash) }}</a>
                                        · {{ $short($vote->user_agent_hash) }}
                                    </td>
                                    <td class="whitespace-nowrap text-gray-500">{{ $edition->toLocal($vote->confirmed_at)->format('j M, H:i:s') }}</td>
                                    <td>
                                        @if ($vote->voided_at)
                                            <x-admin::badge tone="gray">Voided</x-admin::badge>
                                            <span class="block max-w-48 truncate text-xs text-gray-500" title="{{ $vote->void_reason }}">{{ $vote->voider?->name }}: {{ $vote->void_reason }}</span>
                                        @elseif ($vote->reviewed_at)
                                            <x-admin::badge tone="green">Kept</x-admin::badge>
                                        @elseif ($vote->flagged_at)
                                            <x-admin::badge tone="amber">To review</x-admin::badge>
                                        @else
                                            <x-admin::badge tone="green">Counted</x-admin::badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @can('voting.manage')
                    <div class="flex flex-wrap items-end gap-3 border-t border-line bg-gray-50 px-5 py-4">
                        <label class="min-w-64 flex-1 text-sm">
                            <span class="mb-1 block font-medium text-gray-700">Reason (logged; required to void or restore)</span>
                            <input type="text" name="reason" maxlength="500" value="{{ old('reason') }}" placeholder="e.g. 14 voters from one IP within 6 minutes, all for one entry"
                                   class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                        </label>
                        <x-admin::button variant="danger" size="sm" icon="trash" formaction="{{ route('admin.editions.voting.votes.void', [$edition, $round]) }}"
                            data-confirm="Void the selected votes? They stop counting at once.">Void selected</x-admin::button>
                        <x-admin::button variant="secondary" size="sm" icon="check" formaction="{{ route('admin.editions.voting.votes.keep', [$edition, $round]) }}">Keep (reviewed)</x-admin::button>
                        <x-admin::button variant="secondary" size="sm" formaction="{{ route('admin.editions.voting.votes.restore', [$edition, $round]) }}">Restore voided</x-admin::button>
                    </div>
                    @if ($errors->any())
                        <div class="border-t border-red-200 bg-red-50 px-5 py-2 text-sm text-red-700">{{ $errors->first() }}</div>
                    @endif
                @endcan
                <div class="border-t border-line p-4">{{ $votes->links() }}</div>
            @endif
        </x-admin::card>
    </form>

    <script @nonce>
        document.querySelector('[data-select-all]')?.addEventListener('change', (event) => {
            document.querySelectorAll('#vote-selection input[name="votes[]"]').forEach((box) => { box.checked = event.target.checked; });
        });
    </script>
@endsection
