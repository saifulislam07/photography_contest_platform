@extends('admin::layouts.app')

@section('title', 'Contact messages')

@section('content')
    <nav class="mb-4 flex gap-2 text-sm" aria-label="Filter">
        @foreach (['open' => "Open ({$openCount})", 'handled' => 'Handled', 'all' => 'All'] as $key => $filterLabel)
            <a href="{{ route('admin.contact-messages.index', ['status' => $key]) }}"
               @class(['rounded-full px-3 py-1', 'bg-ink text-white' => $status === $key, 'bg-white text-gray-600 hover:bg-gray-50' => $status !== $key])>{{ $filterLabel }}</a>
        @endforeach
    </nav>

    <x-admin::card>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2 pr-4">Received</th>
                        <th class="py-2 pr-4">From</th>
                        <th class="py-2 pr-4">Subject</th>
                        <th class="py-2 pr-4">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($messages as $message)
                        <tr>
                            <td class="py-3 pr-4 text-gray-600"><x-admin::local-time :at="$message->created_at" /></td>
                            <td class="py-3 pr-4">{{ $message->name }} <span class="block text-xs text-gray-500">{{ $message->email }}</span></td>
                            <td class="py-3 pr-4"><a href="{{ route('admin.contact-messages.show', $message) }}" class="font-medium hover:underline">{{ $message->subject }}</a></td>
                            <td class="py-3 pr-4">
                                <span @class(['rounded px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $message->handled_at, 'bg-amber-100 text-amber-800' => ! $message->handled_at])>
                                    {{ $message->handled_at ? 'Handled' : 'Open' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-gray-500">No messages.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $messages->links() }}</div>
    </x-admin::card>
@endsection
