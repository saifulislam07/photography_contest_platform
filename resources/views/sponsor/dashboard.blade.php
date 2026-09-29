@php
    $branding = app(\App\Settings\BrandingSettings::class);
    $siteName = app(\App\Settings\GeneralSettings::class)->site_name;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $sponsor->name }} · Sponsor report · {{ $siteName }}</title>
    @if ($favicon = $branding->faviconUrl())
        <link rel="icon" href="{{ $favicon }}">
    @endif
    <style>:root{--color-accent:{{ $branding->primary_color }};--color-accent-dark:{{ $branding->primary_dark_color }};}</style>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <header class="border-b border-line bg-white">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6">
            <div class="flex items-center gap-4">
                @if ($logo = $sponsor->logoUrl())
                    <img src="{{ $logo }}" alt="{{ $sponsor->name }}" class="h-9 w-auto max-w-40 object-contain">
                @endif
                <div>
                    <p class="font-semibold">{{ $sponsor->name }}</p>
                    <p class="text-xs text-gray-500">Sponsor report · {{ $siteName }}</p>
                </div>
            </div>
            <div class="flex items-center gap-4 text-sm">
                <span class="hidden text-gray-500 sm:inline">{{ auth()->user()?->email }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="font-medium text-gray-600 hover:text-ink">Sign out</button>
                </form>
            </div>
        </div>
    </header>

    <main class="admin-main mx-auto max-w-6xl px-4 py-8 sm:px-6">
        @if ($report)
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold">How {{ $sponsor->name }} is seen</h1>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($editions->count() > 1)
                        <form method="GET">
                            <select name="edition" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" onchange="this.form.submit()" aria-label="Edition">
                                @foreach ($editions as $edition)
                                    <option value="{{ $edition->id }}" @selected($report['edition']->is($edition))>{{ $edition->name }}</option>
                                @endforeach
                            </select>
                        </form>
                    @endif
                    <x-admin::button icon="upload" :href="route('sponsor.report.pdf', ['edition' => $report['edition']->id])">Download PDF report</x-admin::button>
                </div>
            </div>

            @include('sponsor.partials.report')
        @else
            <x-admin::card><x-admin::empty icon="chart" title="Your report will appear here" text="As soon as your logo is shown on the site, impressions and clicks are counted." /></x-admin::card>
        @endif
    </main>
</body>
</html>
