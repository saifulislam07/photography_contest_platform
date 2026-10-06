@extends('admin::layouts.app')

@section('title', $entry->code)

@section('content')
    @if ($prompt = session('refundPrompt'))
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span>This entry was paid for with order <span class="font-mono font-semibold">{{ $prompt['number'] }}</span>. Consider refunding its fee.</span>
            <x-admin::button variant="secondary" size="sm" :href="$prompt['url']">Open order to refund</x-admin::button>
        </div>
    @endif

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('admin.entries.index', ['edition' => $entry->edition_id]) }}" class="text-sm text-gray-500 hover:text-ink">← Entries</a>
            <h2 class="mt-1 text-xl font-semibold">{{ $entry->title ?: 'Untitled' }}</h2>
            <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-600">
                <span class="font-mono">{{ $entry->code }}</span> ·
                {{ $entry->category->name }} · {{ $entry->edition->name }}
                <x-admin::badge :tone="$entry->status->tone()">{{ $entry->status->label() }}</x-admin::badge>
                @if ($entry->ai_declaration->value !== 'none')
                    <x-admin::badge tone="violet">AI: {{ \Illuminate\Support\Str::headline($entry->ai_declaration->value) }}</x-admin::badge>
                @endif
            </p>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @if ($entry->statement)
                <x-admin::card title="Series statement">
                    <p class="whitespace-pre-line text-sm text-gray-700">{{ $entry->statement }}</p>
                </x-admin::card>
            @endif

            @foreach ($images as $i => $row)
                <x-admin::card :title="count($images) > 1 ? 'Image '.($i + 1) : 'Image'" :flush="true">
                    <div class="grid md:grid-cols-5">
                        <div class="flex items-center justify-center bg-gray-900 md:col-span-3">
                            @if ($row['preview'])
                                <x-admin::photo :photo="$row['photo']" :src="$row['preview']" :caption="$entry->code.' · '.($row['image']->title ?: $entry->title ?: 'Untitled')"
                                    class="w-full cursor-zoom-in bg-gray-900" img-class="mx-auto block h-auto max-h-[560px] w-full object-contain" />
                            @else
                                <p class="p-10 text-sm text-gray-400">{{ $row['upload']?->status?->value === 'ready' ? 'Preview unavailable' : 'Still processing' }}</p>
                            @endif
                        </div>
                        <dl class="space-y-2 p-5 text-sm md:col-span-2">
                            @forelse ($row['exif'] as $label => $value)
                                <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ $label }}</dt><dd class="text-right font-medium">{{ $value }}</dd></div>
                            @empty
                                <p class="text-gray-500">No EXIF data in the file.</p>
                            @endforelse
                            @if (($row['upload']?->meta['monochrome_suspect'] ?? false))
                                <p class="rounded-md bg-amber-50 px-2 py-1 text-xs text-amber-800">Colour detected in a monochrome category.</p>
                            @endif
                        </dl>
                    </div>
                </x-admin::card>
            @endforeach

            @if ($duplicates->isNotEmpty())
                <x-admin::card title="Possible duplicates" :flush="true" description="This entry's images next to the images they matched.">
                    @foreach ($duplicates as $dup)
                        <div class="grid items-center gap-4 border-b border-gray-100 p-5 last:border-0 sm:grid-cols-[1fr_auto_1fr]">
                            <div class="text-center">
                                <div class="mx-auto aspect-square w-full max-w-48 overflow-hidden rounded-lg bg-gray-100">
                                    @if ($dup['mineUrl'])<img src="{{ $dup['mineUrl'] }}" alt="" class="size-full object-cover">@endif
                                </div>
                                <p class="mt-1 text-xs text-gray-500">This entry</p>
                            </div>
                            <div class="text-center text-xs">
                                <x-admin::badge :tone="$dup['flag']->exact ? 'red' : 'amber'">{{ $dup['flag']->exact ? 'Identical file' : 'Distance '.$dup['flag']->distance }}</x-admin::badge>
                                <p class="mt-1 text-gray-500">{{ $dup['flag']->same_user ? 'Same photographer' : 'Different photographer' }}</p>
                                @if ($dup['flag']->reviewed_at)
                                    <p class="mt-1 text-gray-500">Reviewed: {{ $dup['flag']->review_outcome === 'not_duplicate' ? 'not a duplicate' : 'actioned' }}</p>
                                @elseif (auth()->user()->can('entries.moderate'))
                                    <form method="POST" action="{{ route('admin.duplicates.dismiss', $dup['flag']) }}" class="mt-2">
                                        @csrf
                                        <x-admin::button variant="secondary" size="sm">Not a duplicate</x-admin::button>
                                    </form>
                                @endif
                            </div>
                            <div class="text-center">
                                <div class="mx-auto aspect-square w-full max-w-48 overflow-hidden rounded-lg bg-gray-100">
                                    @if ($dup['otherUrl'])<img src="{{ $dup['otherUrl'] }}" alt="" class="size-full object-cover">@endif
                                </div>
                                <p class="mt-1 text-xs text-gray-500">
                                    @if ($dup['otherEntry'])
                                        <a href="{{ route('admin.entries.show', $dup['otherEntry']) }}" class="font-mono hover:text-accent">{{ $dup['otherEntry']->code }}</a>
                                        · {{ $dup['otherEntry']->status->label() }}
                                    @else
                                        Upload not in an entry
                                    @endif
                                    · {{ $dup['other']->user?->name }}
                                </p>
                            </div>
                        </div>
                    @endforeach
                </x-admin::card>
            @endif

            <x-admin::card title="History" :flush="true">
                @forelse ($history as $item)
                    <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0">
                        <p>{{ $item->description }}
                            @if ($reason = $item->properties['reason'] ?? null)
                                — <span class="text-gray-600">“{{ $reason }}”</span>
                            @endif
                        </p>
                        <p class="text-xs text-gray-500">{{ $item->causer?->name ?? 'System' }} · {{ $item->created_at?->diffForHumans() }}
                            @if ($item->properties['impersonator_id'] ?? null) · while impersonated @endif
                        </p>
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">Nothing logged yet.</p>
                @endforelse
            </x-admin::card>
        </div>

        <div class="space-y-6">
            <x-admin::card title="Photographer">
                <p class="font-medium">
                    @can('users.view')
                        <a href="{{ route('admin.users.show', $entry->user) }}" class="hover:text-accent">{{ $entry->user->name }}</a>
                    @else
                        {{ $entry->user->name }}
                    @endcan
                </p>
                <p class="text-sm text-gray-600">{{ $entry->user->email }}</p>
                <p class="text-sm text-gray-600">{{ $entry->user->country }}{{ $entry->user->profile?->city ? ' · '.$entry->user->profile->city : '' }}</p>
            </x-admin::card>

            <x-admin::card title="Payment">
                @if ($order)
                    <p class="text-sm">Paid with order
                        @can('orders.view')
                            <a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-semibold hover:text-accent">{{ $order->number }}</a>
                        @else
                            <span class="font-mono">{{ $order->number }}</span>
                        @endcan
                    </p>
                    <p class="text-xs text-gray-500">{{ $order->paid_at?->diffForHumans() }} · {{ $order->status->label() }}</p>
                @else
                    <p class="text-sm text-gray-500">Not paid.</p>
                @endif
            </x-admin::card>

            @if ($entry->moderated_at)
                <x-admin::card title="Last moderation">
                    <p class="text-sm">{{ $entry->moderator?->name ?? 'Staff' }} · {{ $entry->moderated_at->diffForHumans() }}</p>
                    @if ($entry->rejection_reason)
                        <p class="mt-2 rounded-md bg-gray-50 p-3 text-sm text-gray-700">{{ $entry->rejection_reason }}</p>
                    @endif
                </x-admin::card>
            @endif

            @if ($actions->isNotEmpty())
                <x-admin::card title="Moderate" description="The reason is emailed to the entrant and kept in the history.">
                    <form method="POST" action="{{ route('admin.entries.moderate', $entry) }}" class="space-y-4" id="moderate-form"
                          data-confirm="Apply this action? The entrant gets an email.">
                        @csrf
                        <div>
                            <label for="action" class="mb-1.5 block text-sm font-medium text-gray-800">Action</label>
                            <select id="action" name="action" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                                @foreach ($actions as $action)
                                    <option value="{{ $action->value }}">{{ $action->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="template" class="mb-1.5 block text-sm font-medium text-gray-800">Reason template</label>
                            <select id="template" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" data-reason-templates='@json(['reject' => $reasons->reject_reasons, 'disqualify' => $reasons->disqualify_reasons])'>
                                <option value="">— Write your own —</option>
                            </select>
                        </div>
                        <x-admin::textarea name="reason" label="Reason" rows="4" class="font-sans" required maxlength="500" />
                        @error('action')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        <x-admin::button>Apply</x-admin::button>
                    </form>
                </x-admin::card>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script @nonce>
        (() => {
            const action = document.getElementById('action');
            const template = document.getElementById('template');
            const reason = document.getElementById('reason');
            if (!action || !template) return;
            const templates = JSON.parse(template.dataset.reasonTemplates);

            const fill = () => {
                const list = templates[action.value] ?? [];
                template.length = 1;
                list.forEach((text) => template.add(new Option(text, text)));
                template.closest('div').classList.toggle('hidden', list.length === 0);
            };

            template.addEventListener('change', () => { if (template.value) reason.value = template.value; });
            action.addEventListener('change', fill);
            fill();
        })();
    </script>
@endpush
