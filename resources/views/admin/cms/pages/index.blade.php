@extends('admin::layouts.app')

@section('title', 'Pages')

@section('header-actions')
    @can('cms.create')
        <x-admin::button :href="route('admin.pages.create')">New page</x-admin::button>
    @endcan
@endsection

@section('content')
    <x-admin::card>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2 pr-4">Title</th>
                        <th class="py-2 pr-4">Address</th>
                        <th class="py-2 pr-4">Template</th>
                        <th class="py-2 pr-4">Status</th>
                        <th class="py-2 pr-4">Footer</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($pages as $page)
                        <tr>
                            <td class="py-3 pr-4 font-medium">{{ $page->title }}</td>
                            <td class="py-3 pr-4"><a href="{{ $page->url() }}" class="text-gray-600 hover:underline" target="_blank" rel="noopener">/{{ $page->slug }}</a></td>
                            <td class="py-3 pr-4 text-gray-600">{{ $page->template->label() }}</td>
                            <td class="py-3 pr-4">
                                <span @class(['rounded px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $page->is_published, 'bg-gray-100 text-gray-600' => ! $page->is_published])>
                                    {{ $page->is_published ? 'Published' : 'Draft' }}
                                </span>
                            </td>
                            <td class="py-3 pr-4 text-gray-600">{{ $page->show_in_footer ? 'Yes' : '—' }}</td>
                            <td class="py-3 text-right">
                                @can('cms.update')
                                    <a href="{{ route('admin.pages.edit', $page) }}" class="text-accent hover:underline">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-gray-500">No pages yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-admin::card>
@endsection
