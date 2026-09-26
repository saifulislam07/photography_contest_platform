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
                    <nav class="flex items-center gap-4 text-sm">
                        <template v-if="$page.props.auth.user">
                            <a v-if="$page.props.auth.isStaff" :href="route('admin.dashboard')" class="hover:text-accent">Admin</a>
                            <Link v-if="$page.props.auth.isJudge" :href="route('judge.dashboard')" class="hover:text-accent">
                                Judging
                            </Link>
                            <span class="hidden text-muted sm:inline">{{ $page.props.auth.user.name }}</span>
                            <Link :href="route('logout')" method="post" as="button" class="hover:text-accent">Log out</Link>
                        </template>
                        <template v-else>
                            <Link :href="route('login')" class="hover:text-accent">Log in</Link>
                            <Link
                                :href="route('register')"
                                class="rounded-md bg-accent px-3 py-1.5 font-medium text-white hover:bg-accent-dark"
                            >
                                Register
                            </Link>
                        </template>
                    </nav>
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
