@extends('admin::layouts.app')

@section('title', 'Duplicates')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">
            Images that look the same as another upload in the edition — identical files first, then by similarity.
            Dismiss false alarms, or open the entry to reject or disqualify it.
        </p>
        <div class="inline-flex gap-1 rounded-xl border border-line bg-white p-1 text-sm shadow-xs">
            <a href="{{ route('admin.duplicates.index') }}" @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-ink text-white' => ! $reviewed, 'text-gray-600 hover:bg-gray-100' => $reviewed])>To review ({{ $pending }})</a>
            <a href="{{ route('admin.duplicates.index', ['reviewed' => 1]) }}" @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-ink text-white' => $reviewed, 'text-gray-600 hover:bg-gray-100' => ! $reviewed])>Reviewed</a>
        </div>
    </div>

    @if ($flags->isEmpty())
        <x-admin::card>
            <x-admin::empty icon="check" :title="$reviewed ? 'Nothing reviewed yet' : 'No duplicate flags to review'" />
        </x-admin::card>
    @else
        <div class="space-y-4">
            @foreach ($flags as $flag)
                @php([$leftUrl, $rightUrl] = $urls[$flag->id])
                <x-admin::card :flush="true">
                    <div class="grid items-center gap-4 p-5 md:grid-cols-[1fr_auto_1fr]">
                        @foreach ([[$flag->upload, $leftUrl, 'Newer upload'], [$flag->matchedUpload, $rightUrl, 'Earlier upload']] as [$upload, $url, $caption])
                            @php($entry = $upload->entryImage?->entry)
                            <div @class(['flex items-center gap-4', 'md:order-3 md:flex-row-reverse md:text-right' => $loop->last])>
                                <div class="size-36 shrink-0 overflow-hidden rounded-lg bg-gray-100">
                                    @if ($url)<img src="{{ $url }}" alt="" class="size-full object-cover" loading="lazy">@endif
                                </div>
                                <div class="min-w-0 text-sm">
                                    <p class="text-xs uppercase tracking-wide text-gray-400">{{ $caption }}</p>
                                    @if ($entry)
                                        <a href="{{ route('admin.entries.show', $entry) }}" class="font-mono font-semibold hover:text-accent">{{ $entry->code }}</a>
                                        <p class="truncate">{{ $entry->title ?: 'Untitled' }}</p>
                                        <x-admin::badge :tone="$entry->status->tone()">{{ $entry->status->label() }}</x-admin::badge>
                                    @else
                                        <p class="text-gray-500">Not in an entry</p>
                                    @endif
                                    <p class="mt-1 truncate text-xs text-gray-500">{{ $upload->user?->name }} · {{ $upload->created_at?->diffForHumans() }}</p>
                                </div>
                            </div>
                        @endforeach

                        <div class="text-center text-xs md:order-2">
                            <x-admin::badge :tone="$flag->exact ? 'red' : 'amber'">{{ $flag->exact ? 'Identical file' : 'Distance '.$flag->distance.' / 64' }}</x-admin::badge>
                            <p class="mt-1 text-gray-500">{{ $flag->same_user ? 'Same photographer' : 'Different photographers' }}</p>
                            @if ($flag->reviewed_at)
                                <p class="mt-2 text-gray-600">{{ $flag->review_outcome === 'not_duplicate' ? 'Not a duplicate' : 'Actioned' }} · {{ $flag->reviewed_at->diffForHumans() }}</p>
                            @elseif (auth()->user()->can('entries.moderate'))
                                <form method="POST" action="{{ route('admin.duplicates.dismiss', $flag) }}" class="mt-3">
                                    @csrf
                                    <x-admin::button variant="secondary" size="sm" icon="check">Not a duplicate</x-admin::button>
                                </form>
                            @endif
                        </div>
                    </div>
                </x-admin::card>
            @endforeach
        </div>
        <div class="mt-4">{{ $flags->links() }}</div>
    @endif
@endsection
