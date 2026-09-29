@extends('admin::layouts.app')

@section('title', 'Results')

@section('content')
    @include('admin::results.partials.tabs')

    @php($published = $edition->resultsArePublished())

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin::stat label="Entries with a result" :value="number_format($total)" icon="photo" tone="blue" />
        <x-admin::stat label="Finalists and up" :value="number_format(($counts['finalist'] ?? 0) + ($counts['honorable_mention'] ?? 0) + ($counts['winner'] ?? 0))" icon="check" tone="amber" />
        <x-admin::stat label="Awards" :value="number_format($awards)" icon="prizes" tone="red" />
        <x-admin::stat label="Certificates issued" :value="number_format($certificates)" icon="terms" tone="green" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-admin::card title="Publishing checklist" :flush="true" description="Results stay embargoed — no page, email or certificate shows them — until they are published.">
                <ul class="divide-y divide-gray-100">
                    @foreach ($checklist as $item)
                        <li class="flex items-start gap-3 px-5 py-3.5">
                            <span @class([
                                'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                'bg-emerald-100 text-emerald-700' => $item['ok'],
                                'bg-red-100 text-red-700' => ! $item['ok'] && $item['blocking'],
                                'bg-amber-100 text-amber-700' => ! $item['ok'] && ! $item['blocking'],
                            ])>{{ $item['ok'] ? '✓' : ($item['blocking'] ? '✕' : '!') }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium">{{ $item['label'] }} @unless ($item['blocking'])<span class="text-xs font-normal text-gray-400">(optional)</span>@endunless</span>
                                <span class="block text-sm text-gray-500">{{ $item['detail'] }}</span>
                            </span>
                            @if ($item['url'] && ! $item['ok'])
                                <a href="{{ $item['url'] }}" class="shrink-0 text-sm font-medium text-accent hover:underline">Fix →</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-admin::card>

            <x-admin::card title="Results by stage" :flush="true">
                <table class="text-sm">
                    <tbody>
                        @foreach (array_reverse(\App\Enums\ResultStage::cases()) as $stage)
                            <tr>
                                <td><x-admin::badge :tone="$stage->tone()">{{ $stage->label() }}</x-admin::badge></td>
                                <td class="text-right tabular-nums">{{ number_format($counts[$stage->value] ?? 0) }}</td>
                                <td class="w-32 text-right"><a href="{{ route('admin.editions.results.entries', [$edition, 'stage' => $stage->value]) }}" class="text-accent hover:underline">See entries</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-admin::card>
        </div>

        <div class="space-y-6">
            @if ($published)
                <x-admin::card title="Published">
                    <p class="text-sm text-gray-700">
                        {{ $edition->toLocal($edition->results_published_at)->format('j F Y, H:i') }} ({{ $edition->timezone }})
                        {{ $publishedBy ? 'by '.$publishedBy->name : 'by the scheduler' }}.
                    </p>
                    <p class="mt-2 text-sm text-gray-500">Entrants received their personal results; winners were asked for payment details.</p>
                </x-admin::card>

                <x-admin::card title="Prize payouts">
                    <ul class="space-y-1.5 text-sm">
                        @foreach ($payoutStatuses as $status)
                            <li class="flex justify-between"><x-admin::badge :tone="$status->tone()">{{ $status->label() }}</x-admin::badge><span class="tabular-nums">{{ $payouts[$status->value] ?? 0 }}</span></li>
                        @endforeach
                    </ul>
                    @can('payouts.view')<a href="{{ route('admin.payouts.index') }}" class="mt-3 inline-block text-sm font-medium text-accent hover:underline">Open payouts →</a>@endcan
                </x-admin::card>
            @else
                @can('results.publish')
                    <x-admin::card title="Publish">
                        <form method="POST" action="{{ route('admin.editions.results.publish', $edition) }}" class="space-y-3"
                              data-confirm="Publish the results of {{ $edition->name }} now? Every entrant is emailed and certificates are issued. This cannot be undone.">
                            @csrf
                            <p class="text-sm text-gray-600">Publishing lifts the embargo in one moment: results pages open, emails go out on the mail queue, certificates are generated, and the edition moves to the results phase.</p>
                            @error('publish')<p class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>@enderror
                            <x-admin::button icon="check" :disabled="! $ready">Publish results now</x-admin::button>
                            @unless ($ready)<p class="text-xs text-gray-500">Complete the checklist first.</p>@endunless
                        </form>
                    </x-admin::card>

                    <x-admin::card title="Schedule" description="Publish automatically at a set moment (checked every minute). If the checklist is not complete by then, nothing is published and the schedule is cleared.">
                        <form method="POST" action="{{ route('admin.editions.results.schedule', $edition) }}" class="space-y-3">
                            @csrf @method('PUT')
                            <x-admin::input type="datetime-local" name="publish_at" label="Publish at ({{ $edition->timezone }})"
                                :value="old('publish_at', $edition->results_publish_at ? $edition->toLocal($edition->results_publish_at)->format('Y-m-d\TH:i') : null)" />
                            <div class="flex gap-2">
                                <x-admin::button variant="secondary" icon="editions">Save schedule</x-admin::button>
                                @if ($edition->results_publish_at)
                                    <x-admin::button variant="ghost" name="publish_at" value="">Cancel schedule</x-admin::button>
                                @endif
                            </div>
                        </form>
                    </x-admin::card>
                @endcan

                @can('results.manage')
                    <x-admin::card title="Recompute">
                        <p class="text-sm text-gray-600">Results follow the rounds and awards automatically. Recompute after changing rounds by hand; overrides are kept.</p>
                        <form method="POST" action="{{ route('admin.editions.results.compute', $edition) }}" class="mt-3">
                            @csrf
                            <x-admin::button variant="secondary" size="sm">Recompute results</x-admin::button>
                        </form>
                    </x-admin::card>
                @endcan
            @endif
        </div>
    </div>
@endsection
