@php($branding = app(\App\Settings\BrandingSettings::class))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @include('partials.seo-head')
        @include('partials.site-verification')
        @if ($favicon = $branding->faviconUrl())
            <link rel="icon" href="{{ $favicon }}">
        @endif
        {{-- Brand colours from the admin override the Tailwind theme tokens. --}}
        <style>:root{@foreach ($branding->cssVariables() as $var => $value){{ $var }}:{{ $value }};@endforeach}</style>
        @routes(nonce: \Illuminate\Support\Facades\Vite::cspNonce())
        @vite(['resources/css/app.css', 'resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
        @include('partials.analytics')
    </head>
    <body class="bg-paper font-sans text-ink antialiased">
        @inertia
    </body>
</html>
