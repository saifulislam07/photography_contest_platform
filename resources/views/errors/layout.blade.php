<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>

<body class="min-h-screen bg-paper font-sans text-ink antialiased">
    <div class="flex min-h-screen flex-col">
        <header class="container-page flex items-center justify-between border-b border-line py-6">
            <a class="font-serif text-lg font-semibold" href="{{ route('home') }}">{{ config('app.name') }}</a>
            <span class="eyebrow text-muted">International Photography Awards</span>
        </header>

        <main class="container-page flex flex-1 items-center py-16 sm:py-24" aria-labelledby="error-title">
            <div class="w-full">
                <div class="mb-8 flex items-center gap-3">
                    <span class="h-px w-8 bg-accent"></span>
                    <p class="eyebrow text-accent">Request interrupted <span class="text-muted">/
                            @yield('code')</span></p>
                </div>

                <div class="grid items-end gap-10 border-b border-line pb-12 lg:grid-cols-12 lg:gap-8">
                    <div class="lg:col-span-5">
                        <p class="font-serif text-8xl leading-none text-ink sm:text-9xl" aria-hidden="true">
                            @yield('code')</p>
                    </div>
                    <div class="lg:col-span-7 lg:pb-2">
                        <h1 id="error-title" class="max-w-3xl font-serif text-4xl leading-tight sm:text-5xl">
                            @yield('title')</h1>
                        <p class="mt-5 max-w-xl text-base leading-7 text-muted sm:text-lg">@yield('message')</p>
                        <div class="mt-8 flex flex-wrap items-center gap-x-7 gap-y-4">
                            <a class="btn bg-ink text-white hover:bg-accent" href="{{ route('home') }}">Return to
                                homepage</a>
                            <a class="eyebrow text-ink underline decoration-line underline-offset-4 hover:text-accent"
                                href="{{ route('contact') }}">Contact the team</a>
                        </div>
                    </div>
                </div>

                <footer class="flex flex-wrap items-center justify-between gap-3 pt-5 text-xs text-muted">
                    <span>{{ config('app.name') }}</span>
                    <span>HTTP @yield('code')</span>
                </footer>
            </div>
        </main>
    </div>
</body>

</html>
