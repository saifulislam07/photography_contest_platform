<x-admin::card :title="$title">
    <x-slot:actions>
        @can('categories.create')
            <a href="{{ route('admin.editions.prizes.create', ['edition' => $edition, 'category' => $categoryId]) }}" class="text-sm text-accent hover:underline">Add prize</a>
        @endcan
    </x-slot:actions>

    @if ($prizes->isEmpty())
        <p class="text-sm text-gray-500">No prizes.</p>
    @else
        <table class="min-w-full text-left text-sm">
            <thead class="text-xs uppercase text-gray-500">
                <tr>
                    <th class="py-1 pr-4">Rank</th>
                    <th class="py-1 pr-4">Title</th>
                    <th class="py-1 pr-4">Cash</th>
                    <th class="py-1"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($prizes as $prize)
                    <tr>
                        <td class="py-2 pr-4">{{ $prize->rank }}</td>
                        <td class="py-2 pr-4">{{ $prize->title }}</td>
                        <td class="py-2 pr-4">{{ $prize->formattedCash() ?? '—' }}</td>
                        <td class="py-2 text-right">
                            @can('categories.update')
                                <a href="{{ route('admin.editions.prizes.edit', [$edition, $prize]) }}" class="text-accent hover:underline">Edit</a>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-admin::card>
