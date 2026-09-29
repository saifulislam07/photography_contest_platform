@extends('admin::layouts.app')

@section('title', 'Appeals')

@section('content')
    <div class="mb-6 flex flex-wrap gap-1 rounded-xl border border-line bg-white p-1 text-sm shadow-xs">
        <a href="{{ route('admin.appeals.index') }}" @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-ink text-white' => ! $status, 'text-gray-600 hover:bg-gray-100' => $status])>All</a>
        @foreach (\App\Enums\AppealStatus::cases() as $case)
            <a href="{{ route('admin.appeals.index', ['status' => $case->value]) }}"
               @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-ink text-white' => $status === $case, 'text-gray-600 hover:bg-gray-100' => $status !== $case])>{{ $case->label() }}</a>
        @endforeach
    </div>

    <p class="mb-4 text-sm text-gray-600">Entrants may appeal a disqualification once, within {{ config('contest.appeal_days') }} days. Upholding restores the entry.</p>

    @forelse ($appeals as $appeal)
        <x-admin::card class="mb-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.entries.show', $appeal->entry) }}" class="font-mono font-semibold hover:text-accent">{{ $appeal->entry->code }}</a>
                        <x-admin::badge :tone="$appeal->status->tone()">{{ $appeal->status->label() }}</x-admin::badge>
                    </p>
                    <p class="text-sm text-gray-600">{{ $appeal->entry->title ?: 'Untitled' }} · {{ $appeal->entry->category->name }} · {{ $appeal->user->name }} ({{ $appeal->user->email }})</p>
                    <p class="mt-1 text-xs text-gray-500">Disqualified: {{ $appeal->entry->rejection_reason }}</p>
                </div>
                <span class="text-xs text-gray-500">{{ $appeal->created_at?->diffForHumans() }}</span>
            </div>
            <blockquote class="mt-3 whitespace-pre-line border-l-2 border-line pl-3 text-sm text-gray-800">{{ $appeal->reason }}</blockquote>

            @if ($appeal->status->value === 'pending')
                @can('entries.moderate')
                    <form method="POST" action="{{ route('admin.appeals.decide', $appeal) }}" class="mt-4 space-y-3" data-confirm="Record this decision? The entrant is emailed and it is final.">
                        @csrf
                        <div class="flex flex-wrap gap-4 text-sm">
                            <label class="flex items-center gap-2"><input type="radio" name="outcome" value="upheld" class="text-accent"> Uphold — restore the entry</label>
                            <label class="flex items-center gap-2"><input type="radio" name="outcome" value="rejected" checked class="text-accent"> Reject — the disqualification stands</label>
                        </div>
                        <textarea name="decision" rows="3" required maxlength="2000" placeholder="Decision (sent to the entrant)" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></textarea>
                        <x-admin::button size="sm">Decide</x-admin::button>
                    </form>
                @endcan
            @else
                <p class="mt-3 rounded-md bg-gray-50 p-3 text-sm text-gray-700">{{ $appeal->decision }} <span class="block text-xs text-gray-500">{{ $appeal->decider?->name }} · {{ $appeal->decided_at?->diffForHumans() }}</span></p>
            @endif
        </x-admin::card>
    @empty
        <x-admin::card><x-admin::empty icon="check" title="No appeals" /></x-admin::card>
    @endforelse

    <div class="mt-4">{{ $appeals->links() }}</div>
@endsection
