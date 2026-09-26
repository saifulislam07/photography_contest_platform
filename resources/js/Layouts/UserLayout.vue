<script setup>
import { Link } from '@inertiajs/vue3';
import Seo from '@/Components/Seo.vue';
</script>

<template>
    <Seo />
    <div class="flex min-h-screen flex-col">
        <header class="border-b border-line bg-white">
            <slot name="header">
                <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-4 md:px-8">
                    <Link :href="route('home')" class="font-serif text-xl font-bold">
                        {{ $page.props.app.name }}
                    </Link>
                    <span class="text-sm text-muted">{{ $t('My account') }}</span>
                </div>
            </slot>
        </header>

        <div class="mx-auto flex w-full max-w-7xl flex-1 gap-8 px-4 py-8 md:px-8">
            <!-- Phase 7: sidebar (desktop) / bottom nav (mobile) -->
            <aside v-if="$slots.sidebar" class="hidden w-56 shrink-0 md:block">
                <slot name="sidebar" />
            </aside>
            <main class="min-w-0 flex-1">
                <slot />
            </main>
        </div>

        <footer class="border-t border-line bg-white">
            <slot name="footer">
                <div class="mx-auto max-w-7xl px-4 py-4 text-sm text-muted md:px-8">
                    {{ $page.props.app.name }}
                </div>
            </slot>
        </footer>
    </div>
</template>
