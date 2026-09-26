@extends('admin::layouts.app')

@section('title', "Timeline — {$edition->name}")

@section('content')
    <form method="POST" action="{{ route('admin.editions.timeline.update', $edition) }}" class="max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Phase start dates">
            <p class="mb-5 text-sm text-gray-600">
                Enter each start in the edition's timezone, <strong>{{ $edition->timezone }}</strong>.
                A phase lasts until the next one starts; phases must be in order with later dates.
                Leave a phase empty to skip it. Before the first date the edition is in <em>Draft</em>.
            </p>

            <div class="divide-y divide-gray-100">
                @foreach ($phases as $phase)
                    @php($window = $windows->get($phase->value))
                    <div class="grid items-start gap-2 py-3 sm:grid-cols-3">
                        <label for="phase_{{ $phase->value }}" class="pt-2 text-sm font-medium">
                            {{ $phase->label() }}
                            @if ($phase->acceptsSubmissions())
                                <span class="block text-xs font-normal text-green-700">Accepts entries</span>
                            @endif
                        </label>
                        <div class="sm:col-span-2">
                            <input
                                type="datetime-local"
                                id="phase_{{ $phase->value }}"
                                name="phases[{{ $phase->value }}]"
                                value="{{ old("phases.{$phase->value}", $window ? $edition->toLocal($window->starts_at)->format('Y-m-d\TH:i') : '') }}"
                                data-zone="{{ $edition->timezone }}"
                                data-preview="#preview_{{ $phase->value }}"
                                @class([
                                    'block w-full rounded-md border px-3 py-2 text-sm shadow-sm',
                                    'border-red-400' => $errors->has("phases.{$phase->value}"),
                                    'border-gray-300' => ! $errors->has("phases.{$phase->value}"),
                                ])
                            >
                            <p id="preview_{{ $phase->value }}" class="mt-1 text-xs text-gray-500"></p>
                            @error("phases.{$phase->value}")
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </x-admin::card>

        <div class="flex gap-3">
            <x-admin::button>Save timeline</x-admin::button>
            <x-admin::button variant="secondary" :href="route('admin.editions.show', $edition)">Cancel</x-admin::button>
        </div>
    </form>
@endsection
