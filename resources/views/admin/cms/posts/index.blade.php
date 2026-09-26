@extends('admin::layouts.app')

@section('title', 'News')

@section('header-actions')
    @can('cms.create')
        <x-admin::button :href="route('admin.posts.create')">New post</x-admin::button>
    @endcan
@endsection

@section('content')
    <x-admin::card>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2 pr-4">Title</th>
                        <th class="py-2 pr-4">Status</th>
                        <th class="py-2 pr-4">Publish date</th>
                        <th class="py-2 pr-4">Author</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($posts as $post)
                        <tr>
                            <td class="py-3 pr-4 font-medium">{{ $post->title }}</td>
                            <td class="py-3 pr-4">
                                <span @class([
                                    'rounded px-2 py-0.5 text-xs',
                                    'bg-green-100 text-green-800' => $post->status() === 'Published',
                                    'bg-amber-100 text-amber-800' => $post->status() === 'Scheduled',
                                    'bg-gray-100 text-gray-600' => $post->status() === 'Draft',
                                ])>{{ $post->status() }}</span>
                            </td>
                            <td class="py-3 pr-4 text-gray-600">
                                @if ($post->published_at) <x-admin::local-time :at="$post->published_at" /> @else — @endif
                            </td>
                            <td class="py-3 pr-4 text-gray-600">{{ $post->author?->name ?? '—' }}</td>
                            <td class="py-3 text-right">
                                @can('cms.update')
                                    <a href="{{ route('admin.posts.edit', $post) }}" class="text-accent hover:underline">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-gray-500">No posts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $posts->links() }}</div>
    </x-admin::card>
@endsection
