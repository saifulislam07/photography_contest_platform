@extends('admin::layouts.app')

@section('title', $message->subject)

@section('header-actions')
    <x-admin::button variant="secondary" :href="route('admin.contact-messages.index')">Inbox</x-admin::button>
@endsection

@section('content')
    <div class="grid max-w-5xl gap-6 lg:grid-cols-3">
        <x-admin::card title="Message" class="lg:col-span-2">
            <p class="whitespace-pre-line text-sm leading-relaxed">{{ $message->message }}</p>
        </x-admin::card>

        <div class="space-y-6">
            <x-admin::card title="Sender">
                <dl class="space-y-2 text-sm">
                    <div><dt class="text-gray-500">Name</dt><dd>{{ $message->name }}</dd></div>
                    <div><dt class="text-gray-500">Email</dt><dd><a href="mailto:{{ $message->email }}" class="text-accent hover:underline">{{ $message->email }}</a></dd></div>
                    <div><dt class="text-gray-500">Account</dt><dd>{{ $message->user ? $message->user->name.' (#'.$message->user->id.')' : 'Not logged in' }}</dd></div>
                    <div><dt class="text-gray-500">Received</dt><dd><x-admin::local-time :at="$message->created_at" /></dd></div>
                    <div><dt class="text-gray-500">IP</dt><dd class="font-mono text-xs">{{ $message->ip }}</dd></div>
                </dl>
            </x-admin::card>

            <x-admin::card title="Status">
                <p class="mb-3 text-sm">
                    @if ($message->handled_at)
                        Handled by {{ $message->handledBy?->name ?? 'a deleted user' }} · <x-admin::local-time :at="$message->handled_at" />
                    @else
                        Open
                    @endif
                </p>
                @can('cms.update')
                    <form method="POST" action="{{ route('admin.contact-messages.handled', $message) }}">
                        @csrf
                        <x-admin::button :variant="$message->handled_at ? 'secondary' : 'primary'" class="w-full">
                            {{ $message->handled_at ? 'Reopen' : 'Mark as handled' }}
                        </x-admin::button>
                    </form>
                @endcan
            </x-admin::card>
        </div>
    </div>
@endsection
