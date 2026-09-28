@extends('admin::layouts.app')

@section('title', 'Emails')

@section('content')
    @include('admin::emails.partials.tabs')

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <form method="GET" class="flex gap-2">
                <input name="q" value="{{ request('q') }}" placeholder="Search address" class="min-w-0 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" aria-label="Search">
                <x-admin::button variant="secondary">Search</x-admin::button>
            </form>

            <x-admin::card :flush="true">
                @if ($suppressions->isEmpty())
                    <x-admin::empty icon="check" title="No suppressed addresses" text="Hard bounces and spam complaints reported by the mail provider land here." />
                @else
                    <div class="overflow-x-auto">
                        <table>
                            <thead><tr><th>Address</th><th>Reason</th><th>Details</th><th class="text-right">Since</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($suppressions as $suppression)
                                    <tr>
                                        <td class="font-medium">{{ $suppression->email }}</td>
                                        <td class="whitespace-nowrap">
                                            <x-admin::badge :tone="$suppression->reason === 'manual' ? 'gray' : 'red'">{{ $suppression->reasonLabel() }}</x-admin::badge>
                                            @if ($suppression->provider)<span class="ml-1 text-xs text-gray-500">{{ $suppression->provider }}</span>@endif
                                        </td>
                                        <td class="max-w-xs truncate text-xs text-gray-600" title="{{ $suppression->details }}">{{ $suppression->details ?? '—' }}</td>
                                        <td class="text-right text-gray-500"><x-admin::local-time :at="$suppression->created_at" /></td>
                                        <td class="text-right">
                                            @can('emails.update')
                                                <form method="POST" action="{{ route('admin.emails.suppressions.destroy', $suppression) }}"
                                                      data-confirm="Allow email to {{ $suppression->email }} again? Only do this if the address works now — repeated bounces hurt deliverability.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-admin::button variant="ghost" size="sm">Release</x-admin::button>
                                                </form>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="border-t border-line px-5 py-3">{{ $suppressions->links() }}</div>
                @endif
            </x-admin::card>
        </div>

        <div class="space-y-6">
            @can('emails.update')
                <x-admin::card title="Block an address" description="Stops every email to it, including receipts.">
                    <form method="POST" action="{{ route('admin.emails.suppressions.store') }}" class="space-y-4">
                        @csrf
                        <x-admin::input name="email" label="Email" type="email" required maxlength="255" />
                        <x-admin::input name="details" label="Note (optional)" maxlength="250" />
                        <x-admin::button>Block address</x-admin::button>
                    </form>
                </x-admin::card>
            @endcan
            <x-admin::card title="How addresses get here">
                <p class="text-sm text-gray-600">Postmark and Mailgun report hard bounces and spam complaints to
                    <code class="font-mono text-xs">/webhooks/mail/postmark</code> or <code class="font-mono text-xs">/webhooks/mail/mailgun</code>
                    (set up in docs/email.md). Soft bounces are only logged.</p>
            </x-admin::card>
        </div>
    </div>
@endsection
