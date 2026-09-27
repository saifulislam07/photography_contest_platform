{{-- Search console ownership tokens (admin → Settings → SEO). --}}
@php($seoSettings = app(\App\Settings\SeoSettings::class))
@if ($seoSettings->google_site_verification)
    <meta name="google-site-verification" content="{{ $seoSettings->google_site_verification }}">
@endif
@if ($seoSettings->bing_site_verification)
    <meta name="msvalidate.01" content="{{ $seoSettings->bing_site_verification }}">
@endif
