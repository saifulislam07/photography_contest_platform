@extends('admin::layouts.app')

@section('title', 'Report — '.$sponsor->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('admin.sponsors.edit', $sponsor) }}" class="text-sm text-gray-500 hover:text-ink">← {{ $sponsor->name }}</a>
            <h2 class="mt-1 text-xl font-semibold">Exposure report</h2>
        </div>
        @if ($report)
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET">
                    <select name="edition" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                        @foreach ($editions as $edition)
                            <option value="{{ $edition->id }}" @selected($report['edition']->is($edition))>{{ $edition->name }}</option>
                        @endforeach
                    </select>
                </form>
                <x-admin::button variant="secondary" icon="upload" :href="route('admin.sponsors.report.pdf', [$sponsor, $report['edition']])">Download PDF</x-admin::button>
            </div>
        @endif
    </div>

    @if ($report)
        @include('sponsor.partials.report')
    @else
        <x-admin::card><x-admin::empty icon="chart" title="No data yet" text="Add the sponsor to an edition; impressions and clicks are counted from then on." /></x-admin::card>
    @endif
@endsection
