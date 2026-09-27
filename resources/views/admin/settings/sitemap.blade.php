@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    @php($generatedAt = $sitemap->generatedAt())

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-admin::stat label="Status" :value="$sitemap->exists() ? 'Generated' : 'Missing'" icon="sitemap" :tone="$sitemap->exists() ? 'green' : 'amber'" />
        <x-admin::stat label="URLs" :value="number_format($sitemap->urlCount())" icon="globe" tone="blue" />
        <x-admin::stat label="Last generated" :value="$generatedAt?->diffForHumans() ?? '—'" icon="clock" tone="gray"
            :hint="$generatedAt ? $generatedAt->format('Y-m-d H:i').' UTC' : null" />
    </div>

    <x-admin::card title="sitemap.xml" description="Rebuilt every night at 03:00. Regenerate after publishing many pages or posts.">
        <x-slot:actions>
            @if ($sitemap->exists())
                <x-admin::button variant="secondary" size="sm" icon="external" :href="url('sitemap.xml')" target="_blank" rel="noopener">Open</x-admin::button>
            @endif
            @can('settings.update')
                <form method="POST" action="{{ route('admin.settings.sitemap.regenerate') }}">
                    @csrf
                    <x-admin::button size="sm">Regenerate now</x-admin::button>
                </form>
            @endcan
        </x-slot:actions>

        @if ($urls = $sitemap->sampleUrls())
            <ul class="max-h-96 divide-y divide-gray-100 overflow-y-auto text-sm">
                @foreach ($urls as $sitemapUrl)
                    <li class="truncate py-2 font-mono text-xs"><a href="{{ $sitemapUrl }}" target="_blank" rel="noopener" class="hover:text-accent">{{ $sitemapUrl }}</a></li>
                @endforeach
            </ul>
            @if ($sitemap->urlCount() > count($urls))
                <p class="mt-3 text-xs text-gray-500">Showing the first {{ count($urls) }} of {{ $sitemap->urlCount() }} URLs.</p>
            @endif
        @else
            <x-admin::empty icon="sitemap" title="No sitemap yet" text="Generate it now, then submit it in Google Search Console and Bing Webmaster Tools." />
        @endif
    </x-admin::card>
@endsection
