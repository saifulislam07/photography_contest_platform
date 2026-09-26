{{-- Minimal Admin-Kit layout. Swap for the real Admin-Kit while keeping the admin:: namespace. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · Admin · {{ config('app.name') }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
    @stack('head')
</head>
<body class="min-h-screen bg-gray-100 font-sans text-ink antialiased">
    <div class="flex min-h-screen">
        <aside class="hidden w-60 shrink-0 bg-ink text-gray-300 md:block">
            <div class="px-5 py-4 text-lg font-semibold text-white">{{ config('app.name') }}</div>
            <nav class="px-2 text-sm">
                @include('admin::layouts.partials.nav')
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex items-center justify-between border-b border-line bg-white px-6 py-4">
                <h1 class="text-lg font-semibold">@yield('title', 'Dashboard')</h1>
                <div class="flex items-center gap-4 text-sm">
                    @yield('header-actions')
                    <span class="text-gray-500">{{ auth()->user()?->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-gray-600 hover:text-accent">Log out</button>
                    </form>
                </div>
            </header>

            <main class="flex-1 p-6">
                @if (session('status'))
                    <div class="mb-4 rounded border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-4 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                        <ul class="list-inside list-disc">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
    @stack('scripts')
</body>
</html>
