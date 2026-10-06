@php
    $branding = app(\App\Settings\BrandingSettings::class);
    $siteName = app(\App\Settings\GeneralSettings::class)->site_name;
    $user = auth()->user();
    // Fortify flashes status keys; turn them into readable messages.
    $statusMessages = [
        'profile-information-updated' => 'Profile saved.',
        'password-updated' => 'Password changed.',
        'recovery-codes-generated' => 'New recovery codes generated. The old ones no longer work.',
        'two-factor-authentication-confirmed' => 'Two-factor authentication is on.',
        'verification-link-sent' => 'Verification link sent. Check your inbox.',
    ];
    $flash = array_filter([
        'success' => $statusMessages[session('status')] ?? session('status'),
        'error' => session('error'),
    ]);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · Admin · {{ $siteName }}</title>
    @if ($favicon = $branding->faviconUrl())
        <link rel="icon" href="{{ $favicon }}">
    @endif
    {{-- Restore the collapsed sidebar before paint to avoid a layout jump. --}}
    <script @nonce>try { if (localStorage.getItem('admin.sidebar') === 'collapsed' && innerWidth >= 1024) document.documentElement.dataset.sidebar = 'collapsed'; } catch (e) {}</script>
    <style>:root{--color-accent:{{ $branding->primary_color }};--color-accent-dark:{{ $branding->primary_dark_color }};}</style>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
    @stack('head')
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    {{-- Mobile overlay for the off-canvas sidebar --}}
    <div data-sidebar-overlay class="fixed inset-0 z-30 hidden bg-ink/40 backdrop-blur-[1px] lg:hidden"></div>

    <aside data-sidebar-panel
           class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-line bg-white transition-[transform,width] duration-200 lg:translate-x-0 collapsed:lg:w-18"
           aria-label="Admin navigation">
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-line px-4">
            <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 items-center gap-3">
                @if ($logo = $branding->logoUrl())
                    <img src="{{ $logo }}" alt="" class="size-9 shrink-0 rounded-lg object-contain">
                @else
                    <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-accent text-sm font-bold text-white">{{ \Illuminate\Support\Str::of($siteName)->explode(' ')->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') }}</span>
                @endif
                <span class="min-w-0 collapsed:lg:hidden">
                    <span class="block truncate text-sm font-semibold leading-tight">{{ $siteName }}</span>
                    <span class="block text-xs text-gray-500">Admin panel</span>
                </span>
            </a>
            <button type="button" data-sidebar-close class="ml-auto rounded-md p-1.5 text-gray-500 hover:bg-gray-100 lg:hidden" aria-label="Close menu">
                <x-admin::icon name="close" />
            </button>
        </div>

        <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-4 text-sm">
            @include('admin::layouts.partials.nav')
        </nav>

        <div class="hidden border-t border-line p-3 lg:block">
            <button type="button" data-sidebar-collapse class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm text-gray-500 hover:bg-gray-100 hover:text-ink" aria-label="Collapse sidebar">
                <x-admin::icon name="collapse" class="transition-transform collapsed:rotate-180" />
                <span class="collapsed:lg:hidden">Collapse</span>
            </button>
        </div>
    </aside>

    <div class="flex min-h-screen min-w-0 flex-col transition-[padding] duration-200 lg:pl-64 collapsed:lg:pl-18">
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-line bg-white/90 px-4 backdrop-blur sm:px-6">
            <button type="button" data-sidebar-open class="-ml-1 rounded-md p-2 text-gray-600 hover:bg-gray-100 lg:hidden" aria-label="Open menu">
                <x-admin::icon name="menu" />
            </button>

            <div class="min-w-0 flex-1">
                @hasSection('breadcrumb')
                    <nav class="truncate text-xs text-gray-500" aria-label="Breadcrumb">@yield('breadcrumb')</nav>
                @endif
                <h1 class="truncate text-base font-semibold sm:text-lg">@yield('title', 'Dashboard')</h1>
            </div>

            <div class="flex items-center gap-2">
                <div class="hidden items-center gap-2 sm:flex">@yield('header-actions')</div>

                <a href="{{ url('/') }}" target="_blank" rel="noopener" class="hidden items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-ink md:inline-flex">
                    <x-admin::icon name="external" size="size-4" /> View site
                </a>

                <div class="relative" data-dropdown>
                    <button type="button" data-dropdown-toggle class="flex items-center gap-2 rounded-full p-0.5 pr-2 hover:bg-gray-100" aria-haspopup="menu" aria-expanded="false">
                        <span class="grid size-8 place-items-center rounded-full bg-ink text-xs font-semibold text-white">{{ mb_strtoupper(mb_substr($user?->name ?? '?', 0, 1)) }}</span>
                        <x-admin::icon name="chevron-down" size="size-4" class="text-gray-500" />
                    </button>
                    <div data-dropdown-menu class="absolute right-0 mt-2 hidden w-64 overflow-hidden rounded-xl border border-line bg-white shadow-lg" role="menu">
                        <div class="border-b border-line px-4 py-3">
                            <p class="truncate text-sm font-medium">{{ $user?->name }}</p>
                            <p class="truncate text-xs text-gray-500">{{ $user?->email }}</p>
                            @if ($role = $user?->getRoleNames()->first())
                                <span class="mt-2 inline-block rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600">{{ \Illuminate\Support\Str::headline($role) }}</span>
                            @endif
                        </div>
                        <a href="{{ route('admin.profile') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-gray-50" role="menuitem">
                            <x-admin::icon name="user" size="size-4" class="text-gray-500" /> My profile
                        </a>
                        <a href="{{ route('admin.exports.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-gray-50" role="menuitem">
                            <x-admin::icon name="upload" size="size-4" class="text-gray-500" /> My exports
                        </a>
                        @if ($user?->usesPhotographerPanel())
                            <a href="{{ route('account.dashboard') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-gray-50" role="menuitem">
                                <x-admin::icon name="photo" size="size-4" class="text-gray-500" /> Photographer panel
                            </a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm hover:bg-gray-50" role="menuitem">
                                <x-admin::icon name="logout" size="size-4" class="text-gray-500" /> Log out
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        {{-- Kill switches stay visible to staff while they are on (Settings → Operations). --}}
        @php($operations = app(\App\Settings\OperationsSettings::class))
        @if ($operations->paused_gateways || $operations->bannerVisible())
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900 sm:px-6 lg:px-8" role="status">
                <x-admin::icon name="warning" size="size-4" />
                @if ($operations->paused_gateways)
                    <span>Paused at checkout: <strong>{{ implode(', ', $operations->paused_gateways) }}</strong></span>
                @endif
                @if ($operations->bannerVisible())
                    <span>Site banner is showing ({{ $operations->banner_level }})</span>
                @endif
                @can('operations.view')
                    <a href="{{ route('admin.operations.edit') }}" class="font-medium underline underline-offset-2">Operations</a>
                @endcan
            </div>
        @endif

        <main class="admin-main w-full flex-1 px-4 py-6 sm:px-6 lg:px-8">
            @hasSection('header-actions')
                <div class="mb-4 flex flex-wrap gap-2 sm:hidden">@yield('header-actions')</div>
            @endif

            {{-- Shown as toasts by admin.js; this list stays as the no-JS fallback. --}}
            <div data-flash='@json($flash)'>
                @foreach ($flash as $type => $message)
                    <div @class([
                        'mb-4 flex items-start gap-2 rounded-lg border px-4 py-3 text-sm',
                        'border-green-200 bg-green-50 text-green-800' => $type === 'success',
                        'border-red-200 bg-red-50 text-red-800' => $type === 'error',
                    ]) role="status" data-flash-fallback>
                        <x-admin::icon :name="$type === 'success' ? 'check' : 'warning'" size="size-5" />
                        <span>{{ $message }}</span>
                    </div>
                @endforeach
            </div>

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    <p class="mb-1 flex items-center gap-2 font-medium"><x-admin::icon name="warning" size="size-4" /> Please fix the following:</p>
                    <ul class="list-inside list-disc pl-6">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="px-4 py-4 text-center text-xs text-gray-400 sm:px-6">{{ $siteName }} · Admin</footer>
    </div>
    @stack('scripts')
</body>
</html>
