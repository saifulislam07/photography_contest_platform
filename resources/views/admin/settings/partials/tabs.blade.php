@php
    $tabs = [
        'general' => ['General', 'general'],
        'branding' => ['Branding', 'branding'],
        'seo' => ['SEO', 'seo'],
        'analytics' => ['Analytics', 'analytics'],
        'mail' => ['Email / SMTP', 'mail'],
        'billing' => ['Billing', 'money'],
        'moderation' => ['Moderation', 'warning'],
        'privacy' => ['Privacy', 'terms'],
        'storage' => ['Storage', 'storage'],
        'sitemap' => ['Sitemap', 'sitemap'],
        'watermark' => ['Watermark', 'watermark'],
        'gallery' => ['Gallery & press', 'photo'],
    ];
@endphp

<nav class="-mx-4 mb-6 overflow-x-auto px-4 sm:mx-0 sm:px-0" aria-label="Settings sections">
    <div class="inline-flex min-w-full gap-1 rounded-xl border border-line bg-white p-1 shadow-xs sm:min-w-0">
        @foreach ($tabs as $key => [$tabLabel, $icon])
            @php($active = request()->routeIs("admin.settings.{$key}"))
            <a href="{{ route("admin.settings.{$key}") }}"
               @class([
                   'inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium transition',
                   'bg-ink text-white shadow-xs' => $active,
                   'text-gray-600 hover:bg-gray-100 hover:text-ink' => ! $active,
               ])
               @if ($active) aria-current="page" @endif
            ><x-admin::icon :name="$icon" size="size-4" />{{ $tabLabel }}</a>
        @endforeach
    </div>
</nav>
