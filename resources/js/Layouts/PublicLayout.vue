<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <header class="border-b border-line bg-white">
            <slot name="header">
                <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-4 md:px-8">
                    <Link :href="route('home')" class="font-serif text-xl font-bold">
                        {{ $page.props.app.name }}
                    </Link>
                    <!-- Phase 6: main nav + phase-aware CTA -->
                </div>
            </slot>
        </header>

        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-line bg-white">
            <slot name="footer">
                <div class="mx-auto max-w-7xl px-4 py-6 text-sm text-muted md:px-8">
                    &copy; {{ new Date().getFullYear() }} {{ $page.props.app.name }}
                </div>
            </slot>
        </footer>
    </div>
</template>
