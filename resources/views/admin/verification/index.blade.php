@extends('admin::layouts.app')

@section('title', 'Verification')

@section('content')
    <div class="mb-6 flex flex-wrap gap-1 rounded-xl border border-line bg-white p-1 text-sm shadow-xs">
        <a href="{{ route('admin.verification.index') }}" @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-ink text-white' => ! $status, 'text-gray-600 hover:bg-gray-100' => $status])>All</a>
        @foreach (\App\Enums\VerificationStatus::cases() as $case)
            <a href="{{ route('admin.verification.index', ['status' => $case->value]) }}"
               @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-ink text-white' => $status === $case, 'text-gray-600 hover:bg-gray-100' => $status !== $case])>
                {{ $case->label() }} <span class="opacity-60">{{ $counts[$case->value] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <p class="mb-4 text-sm text-gray-600">Ask for proof from a round's results page (select the shortlist) or from an entry. Files received and expired requests are listed first.</p>

    <x-admin::card :flush="true">
        @if ($requests->isEmpty())
            <x-admin::empty icon="check" title="No verification requests" />
        @else
            <table>
                <thead><tr><th>Entry</th><th>Photographer</th><th>Asked for</th><th>Status</th><th class="text-right">Due</th></tr></thead>
                <tbody>
                    @foreach ($requests as $item)
                        <tr>
                            <td>
                                <a href="{{ route('admin.verification.show', $item) }}" class="font-mono font-semibold hover:text-accent">{{ $item->entry->code }}</a>
                                <span class="block max-w-56 truncate text-xs text-gray-500">{{ $item->entry->title ?: 'Untitled' }} · {{ $item->entry->category->name }}</span>
                            </td>
                            <td class="text-sm">{{ $item->entry->user->name }}<span class="block text-xs text-gray-500">{{ $item->entry->user->email }}</span></td>
                            <td class="max-w-64 text-xs text-gray-600">{{ implode(', ', $item->itemLabels()) }}</td>
                            <td>
                                <x-admin::badge :tone="$item->status->tone()">{{ $item->status->label() }}</x-admin::badge>
                                @if ($item->uploads_count)<span class="block text-xs text-gray-500">{{ $item->uploads_count }} {{ \Illuminate\Support\Str::plural('file', $item->uploads_count) }}</span>@endif
                            </td>
                            <td class="whitespace-nowrap text-right text-xs {{ $item->due_at->isPast() && $item->status->isOpen() ? 'font-medium text-red-600' : 'text-gray-500' }}">{{ $item->due_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($requests->hasPages())<div class="border-t border-line px-5 py-3">{{ $requests->links() }}</div>@endif
        @endif
    </x-admin::card>
@endsection
