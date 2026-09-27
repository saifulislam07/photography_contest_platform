<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import LocaleSwitcher from '@/Components/LocaleSwitcher.vue';
import Seo from '@/Components/Seo.vue';
import EmailSignupForm from '@/Components/Site/EmailSignupForm.vue';
import { ctaFor } from '@/utils/phaseCta';

const page = usePage();
const menuOpen = ref(false);
const stopListening = router.on('navigate', () => (menuOpen.value = false));
onBeforeUnmount(stopListening);

const nav = [
    { label: 'Categories', route: 'categories.index', match: 'categories.*' },
    { label: 'Prizes', route: 'prizes', match: 'prizes' },
    { label: 'Jury', route: 'jury', match: 'jury' },
    { label: 'Fees & Deadlines', route: 'fees', match: 'fees' },
    { label: 'News', route: 'blog.index', match: 'blog.*' },
    { label: 'FAQ', route: 'faq', match: 'faq' },
    { label: 'Contact', route: 'contact', match: 'contact' },
];

const cta = computed(() => ctaFor(page));
const socialLabels = { instagram: 'Instagram', facebook: 'Facebook', x: 'X', youtube: 'YouTube', linkedin: 'LinkedIn' };
const isActive = (item) => route().current(item.match);
</script>

<template>
    <Seo />
    <a href="#main" class="sr-only z-50 rounded bg-ink px-4 py-2 text-white focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
        {{ $t('Skip to content') }}
    </a>

    <div class="flex min-h-screen flex-col">
        <header class="sticky top-0 z-40 border-b border-line bg-white/95 backdrop-blur">
            <slot name="header">
                <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 md:px-8">
                    <!-- min-w-0 + truncate: a long site name must never push the CTA off small screens. -->
                    <Link :href="route('home')" class="flex min-w-0 items-center gap-2 font-serif text-base font-bold sm:text-lg md:text-xl">
                        <img v-if="$page.props.app.logoUrl" :src="$page.props.app.logoUrl" :alt="$page.props.app.name" class="h-9 w-auto max-w-40 object-contain" />
                        <span v-else class="truncate" :title="$page.props.app.name">{{ $page.props.app.name }}</span>
                    </Link>

                    <nav class="hidden items-center gap-5 text-sm lg:flex" :aria-label="$t('Main')">
                        <Link
                            v-for="item in nav"
                            :key="item.route"
                            :href="route(item.route)"
                            class="hover:text-accent"
                            :class="isActive(item) ? 'font-semibold text-accent' : ''"
                            :aria-current="isActive(item) ? 'page' : undefined"
                        >
                            {{ $t(item.label) }}
                        </Link>
                    </nav>

                    <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                        <template v-if="$page.props.auth.user">
                            <Link :href="route('account.dashboard')" class="hidden text-sm hover:text-accent sm:inline">{{ $t('My account') }}</Link>
                            <a v-if="$page.props.auth.isStaff" :href="route('admin.dashboard')" class="hidden text-sm hover:text-accent sm:inline">{{ $t('Admin') }}</a>
                            <Link v-if="$page.props.auth.isJudge" :href="route('judge.dashboard')" class="hidden text-sm hover:text-accent sm:inline">{{ $t('Judging') }}</Link>
                            <Link :href="route('logout')" method="post" as="button" class="hidden text-sm hover:text-accent sm:inline">{{ $t('Log out') }}</Link>
                        </template>
                        <Link v-else :href="route('login')" class="hidden text-sm hover:text-accent sm:inline">{{ $t('Log in') }}</Link>

                        <Link :href="cta.href" class="rounded-md bg-accent px-3 py-2 text-sm font-semibold whitespace-nowrap text-white hover:bg-accent-dark md:px-4">
                            {{ $t(cta.label) }}
                        </Link>

                        <button
                            type="button"
                            class="rounded-md p-2 lg:hidden"
                            :aria-expanded="menuOpen"
                            aria-controls="mobile-menu"
                            @click="menuOpen = !menuOpen"
                        >
                            <span class="sr-only">{{ $t('Menu') }}</span>
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path v-if="!menuOpen" stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
                                <path v-else stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                            </svg>
                        </button>
                    </div>
                </div>

                <nav v-show="menuOpen" id="mobile-menu" class="border-t border-line px-4 pb-4 lg:hidden" :aria-label="$t('Main')">
                    <ul class="divide-y divide-line">
                        <li v-for="item in nav" :key="item.route">
                            <Link :href="route(item.route)" class="block py-3" :class="isActive(item) ? 'font-semibold text-accent' : ''">{{ $t(item.label) }}</Link>
                        </li>
                        <li v-if="!$page.props.auth.user"><Link :href="route('login')" class="block py-3">{{ $t('Log in') }}</Link></li>
                        <template v-else>
                            <li><Link :href="route('account.dashboard')" class="block py-3">{{ $t('My account') }}</Link></li>
                            <li><Link :href="route('logout')" method="post" as="button" class="block w-full py-3 text-left">{{ $t('Log out') }}</Link></li>
                        </template>
                    </ul>
                </nav>
            </slot>
        </header>

        <main id="main" class="flex-1" tabindex="-1">
            <slot />
        </main>

        <footer class="bg-ink text-white/80">
            <slot name="footer">
                <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 md:grid-cols-3 md:px-8">
                    <div class="space-y-3">
                        <p class="font-serif text-xl font-bold text-white">{{ $page.props.app.name }}</p>
                        <p v-if="$page.props.app.tagline" class="text-sm">{{ $page.props.app.tagline }}</p>
                        <ul v-if="Object.keys($page.props.app.socialLinks).length" class="flex flex-wrap gap-4 pt-2 text-sm">
                            <li v-for="(url, network) in $page.props.app.socialLinks" :key="network">
                                <a :href="url" target="_blank" rel="noopener noreferrer" class="hover:text-white">{{ socialLabels[network] ?? network }}</a>
                            </li>
                        </ul>
                    </div>

                    <nav :aria-label="$t('Footer')">
                        <ul class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                            <li v-for="item in $page.props.footerPages" :key="item.url">
                                <Link :href="item.url" class="hover:text-white">{{ item.title }}</Link>
                            </li>
                            <li><Link :href="route('faq')" class="hover:text-white">{{ $t('FAQ') }}</Link></li>
                            <li><Link :href="route('blog.index')" class="hover:text-white">{{ $t('News') }}</Link></li>
                        </ul>
                    </nav>

                    <div>
                        <p class="mb-3 font-semibold text-white">{{ $t('Newsletter') }}</p>
                        <EmailSignupForm list="newsletter" source="footer" button-label="Subscribe" dark />
                    </div>
                </div>
                <div class="border-t border-white/10">
                    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-4 text-xs md:px-8">
                        <p>&copy; {{ new Date().getFullYear() }} {{ $page.props.app.name }}</p>
                        <LocaleSwitcher />
                    </div>
                </div>
            </slot>
        </footer>
    </div>
</template>
