<nav class="mb-6 flex gap-2 border-b border-gray-200 text-sm" aria-label="Settings sections">
    @foreach (['general' => 'General', 'seo' => 'SEO', 'branding' => 'Branding', 'watermark' => 'Watermark'] as $key => $tabLabel)
        <a href="{{ route("admin.settings.{$key}") }}"
           @class([
               '-mb-px border-b-2 px-3 py-2',
               'border-accent font-medium text-ink' => request()->routeIs("admin.settings.{$key}"),
               'border-transparent text-gray-500 hover:text-ink' => ! request()->routeIs("admin.settings.{$key}"),
           ])
           @if (request()->routeIs("admin.settings.{$key}")) aria-current="page" @endif
        >{{ $tabLabel }}</a>
    @endforeach
</nav>
