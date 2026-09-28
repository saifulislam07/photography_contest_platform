@extends('admin::layouts.app')

@section('title', 'Entries')

@section('content')
    @php($select = 'rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm')

    <form method="GET" class="mb-4 grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
        <input name="q" value="{{ request('q') }}" placeholder="Code, title, name or email" class="rounded-lg border border-gray-300 px-3 py-2 text-sm lg:col-span-2" aria-label="Search">
        <select name="edition" class="{{ $select }}" aria-label="Edition">
            @foreach ($editions as $id => $name)
                <option value="{{ $id }}" @selected((int) $filters['edition'] === $id)>{{ $name }}</option>
            @endforeach
        </select>
        <select name="category" class="{{ $select }}" aria-label="Category">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((int) request('category') === $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        <select name="status" class="{{ $select }}" aria-label="Status">
            <option value="">All statuses</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <select name="ai" class="{{ $select }}" aria-label="AI declaration">
            <option value="">Any AI declaration</option>
            @foreach ($aiOptions as $option)
                <option value="{{ $option->value }}" @selected(request('ai') === $option->value)>{{ \Illuminate\Support\Str::headline($option->value) }}</option>
            @endforeach
        </select>
        <div class="flex flex-wrap items-center gap-3 lg:col-span-6">
            <input name="country" value="{{ request('country') }}" maxlength="2" placeholder="Country (BD)" class="w-32 rounded-lg border border-gray-300 px-3 py-1.5 text-sm uppercase" aria-label="Country">
            <label class="flex items-center gap-2 text-sm text-gray-600">From <input type="date" name="from" value="{{ request('from') }}" class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
            <label class="flex items-center gap-2 text-sm text-gray-600">to <input type="date" name="to" value="{{ request('to') }}" class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm"></label>
            <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="duplicates" value="1" @checked(request('duplicates')) class="rounded border-gray-300 text-accent"> Duplicate flag</label>
            <div class="ml-auto flex gap-2">
                <x-admin::button variant="ghost" :href="route('admin.entries.index')">Reset</x-admin::button>
                <x-admin::button variant="secondary">Filter</x-admin::button>
            </div>
        </div>
    </form>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">{{ number_format($entries->total()) }} {{ \Illuminate\Support\Str::plural('entry', $entries->total()) }}</p>
        @can('entries.export')
            <form method="POST" action="{{ route('admin.entries.export') }}" class="flex items-center gap-2">
                @csrf
                @foreach (array_filter($filters, fn ($v) => $v !== null && $v !== '') as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <select name="format" class="rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-sm" aria-label="Export format">
                    @foreach (\App\Models\Export::FORMATS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <x-admin::button variant="secondary" size="sm" icon="upload">Export these entries</x-admin::button>
            </form>
        @endcan
    </div>

    <form method="POST" action="{{ route('admin.entries.bulk') }}" id="bulk-form">
        @csrf
        @if ($actions !== [])
            <div id="bulk-bar" class="sticky top-16 z-10 mb-3 hidden flex-wrap items-center gap-2 rounded-xl border border-ink bg-ink p-3 text-sm text-white shadow-lg">
                <span><span id="bulk-count">0</span> selected</span>
                <select name="action" class="rounded-lg border-0 bg-white/10 px-2 py-1.5 text-sm text-white" aria-label="Action" required>
                    @foreach ($actions as $action)
                        <option value="{{ $action->value }}" class="text-ink">{{ $action->label() }}</option>
                    @endforeach
                </select>
                <input name="reason" list="reason-templates" required maxlength="500" placeholder="Reason (emailed to the entrants)"
                       class="min-w-64 flex-1 rounded-lg border-0 bg-white px-3 py-1.5 text-sm text-ink">
                <datalist id="reason-templates">
                    @foreach ([...$reasons->reject_reasons, ...$reasons->disqualify_reasons] as $reason)
                        <option value="{{ $reason }}"></option>
                    @endforeach
                </datalist>
                <button type="submit" class="rounded-lg bg-accent px-3 py-1.5 font-medium hover:bg-accent-dark"
                        data-confirm="Apply this action to the selected entries? Each entrant gets an email.">Apply</button>
            </div>
        @endif

        <x-admin::card :flush="true">
            @if ($entries->isEmpty())
                <x-admin::empty icon="photo" title="No entries match" text="Change the filters or pick another edition." />
            @else
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                @if ($actions !== [])
                                    <th class="w-10"><input type="checkbox" id="select-all" class="rounded border-gray-300 text-accent" aria-label="Select all on this page"></th>
                                @endif
                                <th>Entry</th><th>Photographer</th><th>Category</th><th>Status</th><th class="text-right">Updated</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($entries as $entry)
                                <tr>
                                    @if ($actions !== [])
                                        <td><input type="checkbox" name="ids[]" value="{{ $entry->id }}" class="rounded border-gray-300 text-accent" data-bulk-item aria-label="Select {{ $entry->code }}"></td>
                                    @endif
                                    <td>
                                        <a href="{{ route('admin.entries.show', $entry) }}" class="flex items-center gap-3">
                                            <span class="size-12 shrink-0 overflow-hidden rounded-md bg-gray-100">
                                                @if ($thumbs[$entry->id])
                                                    <img src="{{ $thumbs[$entry->id] }}" alt="" class="size-full object-cover" loading="lazy">
                                                @endif
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block truncate font-medium hover:text-accent">{{ $entry->title ?: 'Untitled' }}</span>
                                                <span class="flex items-center gap-1.5 text-xs text-gray-500">
                                                    <span class="font-mono">{{ $entry->code }}</span>
                                                    @if ($entry->images_count > 1) · {{ $entry->images_count }} images @endif
                                                    @if (in_array($entry->id, $flagged, true))<x-admin::badge tone="amber">Duplicate?</x-admin::badge>@endif
                                                    @if ($entry->ai_declaration->value !== 'none')<x-admin::badge tone="violet">AI</x-admin::badge>@endif
                                                </span>
                                            </span>
                                        </a>
                                    </td>
                                    <td>
                                        <a href="{{ auth()->user()->can('users.view') ? route('admin.users.show', $entry->user_id) : '#' }}" class="hover:text-accent">{{ $entry->user->name }}</a>
                                        <span class="block text-xs text-gray-500">{{ $entry->user->email }} · {{ $entry->user->country }}</span>
                                    </td>
                                    <td class="text-gray-700">{{ $entry->category->name }}</td>
                                    <td><x-admin::badge :tone="$entry->status->tone()">{{ $entry->status->label() }}</x-admin::badge></td>
                                    <td class="whitespace-nowrap text-right text-xs text-gray-500">{{ $entry->updated_at?->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-line px-5 py-3">{{ $entries->links() }}</div>
            @endif
        </x-admin::card>
    </form>
@endsection

@push('scripts')
    <script>
        (() => {
            const bar = document.getElementById('bulk-bar');
            const count = document.getElementById('bulk-count');
            const items = [...document.querySelectorAll('[data-bulk-item]')];
            const all = document.getElementById('select-all');
            if (!bar) return;

            const update = () => {
                const n = items.filter((i) => i.checked).length;
                count.textContent = n;
                bar.classList.toggle('hidden', n === 0);
                bar.classList.toggle('flex', n > 0);
                if (all) all.checked = n > 0 && n === items.length;
            };

            items.forEach((i) => i.addEventListener('change', update));
            all?.addEventListener('change', () => { items.forEach((i) => { i.checked = all.checked; }); update(); });
        })();
    </script>
@endpush
