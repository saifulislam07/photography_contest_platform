{{--
    Server-rendered SEO tags for crawlers and link previews. Keys in data-inertia
    match the head-key values in resources/js/Components/Seo.vue, so Inertia
    replaces these tags in place during client-side navigation.
--}}
@php($seo = $page['props']['seo'] ?? null)

@if ($seo)
    <title data-inertia="">{{ $seo['title'] }}</title>
    @if ($seo['description'])
        <meta data-inertia="description" name="description" content="{{ $seo['description'] }}">
    @endif
    <meta data-inertia="robots" name="robots" content="{{ $seo['robots'] }}">
    <link data-inertia="canonical" rel="canonical" href="{{ $seo['canonical'] }}">

    <meta data-inertia="og:type" property="og:type" content="{{ $seo['type'] }}">
    <meta data-inertia="og:site_name" property="og:site_name" content="{{ $seo['siteName'] }}">
    <meta data-inertia="og:title" property="og:title" content="{{ $seo['title'] }}">
    @if ($seo['description'])
        <meta data-inertia="og:description" property="og:description" content="{{ $seo['description'] }}">
    @endif
    <meta data-inertia="og:url" property="og:url" content="{{ $seo['canonical'] }}">
    <meta data-inertia="og:locale" property="og:locale" content="{{ $seo['locale'] }}">
    @if ($seo['image'])
        <meta data-inertia="og:image" property="og:image" content="{{ $seo['image'] }}">
    @endif
    @if ($seo['publishedTime'])
        <meta data-inertia="article:published_time" property="article:published_time" content="{{ $seo['publishedTime'] }}">
    @endif

    <meta data-inertia="twitter:card" name="twitter:card" content="{{ $seo['twitterCard'] }}">
    <meta data-inertia="twitter:title" name="twitter:title" content="{{ $seo['title'] }}">
    @if ($seo['description'])
        <meta data-inertia="twitter:description" name="twitter:description" content="{{ $seo['description'] }}">
    @endif
    @if ($seo['image'])
        <meta data-inertia="twitter:image" name="twitter:image" content="{{ $seo['image'] }}">
    @endif

    @foreach ($seo['alternates'] as $hreflang => $href)
        <link data-inertia="alternate-{{ $hreflang }}" rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">
    @endforeach
@else
    <title>{{ config('app.name') }}</title>
@endif
