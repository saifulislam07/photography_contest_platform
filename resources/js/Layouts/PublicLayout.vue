<script setup>
import { Link } from '@inertiajs/vue3';
import LocaleSwitcher from '@/Components/LocaleSwitcher.vue';
import Seo from '@/Components/Seo.vue';

const socialLabels = { instagram: 'Instagram', facebook: 'Facebook', x: 'X', youtube: 'YouTube', linkedin: 'LinkedIn' };
</script>

<template>
    <Seo />
    <div class="flex min-h-screen flex-col">
        <header class="border-b border-line bg-white">
            <slot name="header">
                <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-4 md:px-8">
                    <Link :href="route('home')" class="flex items-center gap-2 font-serif text-xl font-bold">
                        <img v-if="$page.props.app.logoUrl" :src="$page.props.app.logoUrl" :alt="$page.props.app.name" class="h-8 w-auto" />
                        <span v-else>{{ $page.props.app.name }}</span>
                    </Link>
                    <!-- Phase 6: main nav + phase-aware CTA -->
                    <nav class="flex items-center gap-4 text-sm">
                        <template v-if="$page.props.auth.user">
                            <a v-if="$page.props.auth.isStaff" :href="route('admin.dashboard')" class="hover:text-accent">{{ $t('Admin') }}</a>
                            <Link v-if="$page.props.auth.isJudge" :href="route('judge.dashboard')" class="hover:text-accent">
                                {{ $t('Judging') }}
                            </Link>
                            <span class="hidden text-muted sm:inline">{{ $page.props.auth.user.name }}</span>
                            <Link :href="route('logout')" method="post" as="button" class="hover:text-accent">{{ $t('Log out') }}</Link>
                        </template>
                        <template v-else>
                            <Link :href="route('login')" class="hover:text-accent">{{ $t('Log in') }}</Link>
                            <Link
                                :href="route('register')"
                                class="rounded-md bg-accent px-3 py-1.5 font-medium text-white hover:bg-accent-dark"
                            >
                                {{ $t('Register') }}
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
                <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-8 text-sm text-muted md:flex-row md:items-start md:justify-between md:px-8">
                    <div class="space-y-2">
                        <p class="font-serif text-base font-bold text-ink">{{ $page.props.app.name }}</p>
                        <p v-if="$page.props.app.tagline">{{ $page.props.app.tagline }}</p>
                        <p>&copy; {{ new Date().getFullYear() }} {{ $page.props.app.name }}</p>
                    </div>

                    <nav v-if="$page.props.footerPages.length" :aria-label="$t('Footer')">
                        <ul class="flex flex-wrap gap-x-4 gap-y-2 md:max-w-md">
                            <li v-for="item in $page.props.footerPages" :key="item.url">
                                <Link :href="item.url" class="hover:text-ink">{{ item.title }}</Link>
                            </li>
                        </ul>
                    </nav>

                    <div class="flex flex-col gap-3 md:items-end">
                        <ul v-if="Object.keys($page.props.app.socialLinks).length" class="flex gap-3">
                            <li v-for="(url, network) in $page.props.app.socialLinks" :key="network">
                                <a :href="url" target="_blank" rel="noopener noreferrer" class="hover:text-ink">{{ socialLabels[network] ?? network }}</a>
                            </li>
                        </ul>
                        <!-- Phase 6: newsletter signup -->
                        <LocaleSwitcher />
                    </div>
                </div>
            </slot>
        </footer>
    </div>
</template>
