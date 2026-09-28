@extends('admin::layouts.app')

@section('title', 'Emails')

@section('content')
    @include('admin::emails.partials.tabs')

    @if ($missing > 0)
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            {{ $missing }} built-in {{ Str::plural('template', $missing) }} not in the database yet — they are sent with the default text.
            Run <code class="font-mono">php artisan emails:sync-templates</code> to make them editable.
        </div>
    @endif

    <div class="space-y-6">
        @foreach ($groups as $category => $templates)
            <x-admin::card :title="$category" :flush="true"
                :description="$templates->first()->category->isTransactional() ? 'Always sent — people cannot unsubscribe from these.' : 'Honour notification preferences and carry a one-click unsubscribe link.'">
                <div class="overflow-x-auto">
                    <table class="table-fixed">
                        <colgroup><col class="w-[36%]"><col class="w-[32%]"><col class="w-[10%]"><col class="w-[8%]"><col class="w-[14%]"></colgroup>
                        <thead><tr><th>Email</th><th>Subject</th><th class="text-right">Sent · 30d</th><th>Status</th><th class="text-right">Updated</th></tr></thead>
                        <tbody>
                            @foreach ($templates as $template)
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.emails.templates.edit', $template) }}" class="font-semibold hover:text-accent">{{ $catalog->get($template->key)->name }}</a>
                                        <span class="block max-w-sm text-xs text-gray-500">{{ $template->description }}</span>
                                    </td>
                                    <td class="truncate font-mono text-xs text-gray-600" title="{{ $template->subject }}">{{ $template->subject }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($sent[$template->key] ?? 0) }}</td>
                                    <td>
                                        @if ($template->is_active || $template->category->isTransactional())
                                            <x-admin::badge tone="green">On</x-admin::badge>
                                        @else
                                            <x-admin::badge>Off</x-admin::badge>
                                        @endif
                                    </td>
                                    <td class="text-right text-xs text-gray-500">{{ $template->updated_at->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin::card>
        @endforeach
    </div>
@endsection
