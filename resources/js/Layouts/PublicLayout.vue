<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import LocaleSwitcher from '@/Components/LocaleSwitcher.vue';
import CookieBanner from '@/Components/CookieBanner.vue';
import ImpersonationBanner from '@/Components/ImpersonationBanner.vue';
import SiteBanner from '@/Components/SiteBanner.vue';
import Seo from '@/Components/Seo.vue';
import EmailSignupForm from '@/Components/Site/EmailSignupForm.vue';
import SponsorStrip from '@/Components/Site/SponsorStrip.vue';
import { ctaFor } from '@/utils/phaseCta';

const page = usePage();
const menuOpen = ref(false);
const stopListening = router.on('navigate', () => (menuOpen.value = false));
onBeforeUnmount(() => {
    stopListening();
    document.documentElement.classList.remove('overflow-hidden');
});
// Lock page scroll behind the full-screen mobile menu.
watch(menuOpen, (open) => document.documentElement.classList.toggle('overflow-hidden', open));

const nav = computed(() => [
    { label: 'Categories', route: 'categories.index', match: 'categories.*' },
    { label: 'Prizes', route: 'prizes', match: 'prizes' },
    { label: 'Jury', route: 'jury', match: 'jury' },
    ...(page.props.galleryPublished ? [{ label: 'Winners', route: 'winners', match: 'winners*' }] : []),
    ...(page.props.peoplesChoice ? [{ label: 'Vote', route: 'voting', match: 'voting*' }] : []),
    { label: 'Fees & Deadlines', route: 'fees', match: 'fees' },
    ...((page.props.sponsors ?? []).length ? [{ label: 'Sponsors', route: 'sponsors', match: 'sponsors' }] : []),
    { label: 'News', route: 'blog.index', match: 'blog.*' },
    { label: 'FAQ', route: 'faq', match: 'faq' },
    { label: 'Contact', route: 'contact', match: 'contact' },
]);

const cta = computed(() => ctaFor(page));
const socialLabels = { instagram: 'Instagram', facebook: 'Facebook', x: 'X', youtube: 'YouTube', linkedin: 'LinkedIn' };
const isActive = (item) => route().current(item.match);

function openCookieSettings() {
    window.dispatchEvent(new Event('open-cookie-settings'));
}
</script>

<template>
    <Seo />
    <ImpersonationBanner />
    <SiteBanner />
    <CookieBanner />
    <a href="#main" class="sr-only z-[60] bg-ink px-4 py-2 text-white focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
        {{ $t('Skip to content') }}
    </a>

    <div class="flex min-h-screen flex-col">
        <header class="sticky top-0 z-40 border-b border-line bg-paper/90 backdrop-blur-md">
            <slot name="header">
                <div class="container-page flex h-16 items-center justify-between gap-4 md:h-[4.5rem]">
                    <!-- min-w-0 + truncate: a long site name must never push the CTA off small screens. -->
                    <Link :href="route('home')" class="flex min-w-0 items-center gap-3">
                        <img v-if="$page.props.app.logoUrl" :src="$page.props.app.logoUrl" :alt="$page.props.app.name" class="h-9 w-auto max-w-40 object-contain" />
                        <span v-else class="truncate font-serif text-lg leading-none font-semibold tracking-tight sm:text-xl" :title="$page.props.app.name">{{ $page.props.app.name }}</span>
                    </Link>

                    <nav class="hidden items-center gap-5 xl:flex 2xl:gap-7" :aria-label="$t('Main')">
                        <Link
                            v-for="item in nav"
                            :key="item.route"
                            :href="route(item.route)"
                            class="relative py-2 text-[12px] font-medium tracking-[0.12em] whitespace-nowrap uppercase transition-colors hover:text-accent"
                            :class="isActive(item) ? 'text-ink after:absolute after:inset-x-0 after:-bottom-px after:h-px after:bg-ink' : 'text-ink/70'"
                            :aria-current="isActive(item) ? 'page' : undefined"
                        >
                            {{ $t(item.label) }}
                        </Link>
                    </nav>

                    <div class="flex shrink-0 items-center gap-3 sm:gap-4 2xl:gap-5">
                        <template v-if="$page.props.auth.user">
                            <a v-if="$page.props.auth.isStaff" :href="route('admin.dashboard')" class="hidden text-[12px] font-medium tracking-[0.14em] whitespace-nowrap text-ink/70 uppercase hover:text-accent md:inline">{{ $t('Admin') }}</a>
                            <Link v-if="$page.props.auth.isJudge" :href="route('judge.dashboard')" class="hidden text-[12px] font-medium tracking-[0.14em] whitespace-nowrap text-ink/70 uppercase hover:text-accent md:inline">{{ $t('Judging') }}</Link>
                            <!-- Staff have no photographer panel; their profile is in the admin. -->
                            <Link v-if="$page.props.auth.isPhotographer" :href="route('account.dashboard')" class="hidden text-[12px] font-medium tracking-[0.14em] whitespace-nowrap text-ink/70 uppercase hover:text-accent md:inline">{{ $t('My account') }}</Link>
                        </template>
                        <Link v-else :href="route('login')" class="hidden text-[12px] font-medium tracking-[0.14em] text-ink/70 uppercase hover:text-accent md:inline">{{ $t('Log in') }}</Link>

                        <Link :href="cta.href" class="btn bg-ink px-4 py-2.5 text-white hover:bg-accent sm:px-5">
                            {{ $t(cta.label) }}
                        </Link>

                        <button
                            type="button"
                            class="-mr-2 p-2 xl:hidden"
                            :aria-expanded="menuOpen"
                            aria-controls="mobile-menu"
                            @click="menuOpen = !menuOpen"
                        >
                            <span class="sr-only">{{ $t('Menu') }}</span>
                            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path v-if="!menuOpen" stroke-linecap="round" d="M4 8h16M4 16h16" />
                                <path v-else stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                            </svg>
                        </button>
                    </div>
                </div>

                <nav
                    v-show="menuOpen"
                    id="mobile-menu"
                    class="fixed inset-x-0 top-16 bottom-0 overflow-y-auto bg-paper md:top-[4.5rem] xl:hidden"
                    :aria-label="$t('Main')"
                >
                    <div class="container-page py-8">
                        <ul class="border-t border-line">
                            <li v-for="item in nav" :key="item.route" class="border-b border-line">
                                <Link :href="route(item.route)" class="flex items-center justify-between py-4 font-serif text-2xl" :class="isActive(item) ? 'text-accent' : ''">
                                    {{ $t(item.label) }}
                                    <span aria-hidden="true" class="text-base text-muted">&rarr;</span>
                                </Link>
                            </li>
                        </ul>
                        <ul class="mt-8 space-y-3 text-sm tracking-[0.14em] uppercase">
                            <li v-if="!$page.props.auth.user"><Link :href="route('login')">{{ $t('Log in') }}</Link></li>
                            <li v-if="!$page.props.auth.user"><Link :href="route('register')">{{ $t('Create account') }}</Link></li>
                            <template v-else>
                                <li v-if="$page.props.auth.isPhotographer"><Link :href="route('account.dashboard')">{{ $t('My account') }}</Link></li>
                                <li v-if="$page.props.auth.isStaff"><a :href="route('admin.dashboard')">{{ $t('Admin') }}</a></li>
                                <li v-if="$page.props.auth.isJudge"><Link :href="route('judge.dashboard')">{{ $t('Judging') }}</Link></li>
                                <li><Link :href="route('logout')" method="post" as="button" class="uppercase">{{ $t('Log out') }}</Link></li>
                            </template>
                        </ul>
                    </div>
                </nav>
            </slot>
        </header>

        <main id="main" class="flex-1" tabindex="-1">
            <slot />
        </main>

        <footer class="border-t border-line bg-white">
            <slot name="footer">
                <div class="container-page grid gap-12 py-16 md:grid-cols-12 md:py-20">
                    <div class="md:col-span-5">
                        <p class="font-serif text-3xl leading-tight font-semibold">{{ $page.props.app.name }}</p>
                        <p v-if="$page.props.app.tagline" class="mt-3 max-w-sm text-muted">{{ $page.props.app.tagline }}</p>
                        <div class="mt-8 max-w-md">
                            <p class="eyebrow mb-3 text-muted">{{ $t('Newsletter') }}</p>
                            <EmailSignupForm list="newsletter" source="footer" button-label="Subscribe" />
                        </div>
                    </div>

                    <nav class="md:col-span-3 md:col-start-7" :aria-label="$t('Contest')">
                        <p class="eyebrow mb-4 text-muted">{{ $t('Contest') }}</p>
                        <ul class="space-y-2.5 text-sm">
                            <li v-for="item in nav.slice(0, 5)" :key="item.route">
                                <Link :href="route(item.route)" class="hover:text-accent">{{ $t(item.label) }}</Link>
                            </li>
                        </ul>
                    </nav>

                    <nav class="md:col-span-3" :aria-label="$t('Footer')">
                        <p class="eyebrow mb-4 text-muted">{{ $t('Information') }}</p>
                        <ul class="space-y-2.5 text-sm">
                            <li v-for="item in $page.props.footerPages" :key="item.url">
                                <Link :href="item.url" class="hover:text-accent">{{ item.title }}</Link>
                            </li>
                            <li><Link :href="route('faq')" class="hover:text-accent">{{ $t('FAQ') }}</Link></li>
                            <li><Link :href="route('blog.index')" class="hover:text-accent">{{ $t('News') }}</Link></li>
                            <li v-if="$page.props.galleryPublished"><Link :href="route('winners.archive')" class="hover:text-accent">{{ $t('Archive') }}</Link></li>
                            <li><Link :href="route('press')" class="hover:text-accent">{{ $t('Press') }}</Link></li>
                        </ul>
                    </nav>
                </div>

                <div v-if="($page.props.sponsors ?? []).some((s) => s.placements.includes('footer'))" class="border-t border-line">
                    <div class="container-page py-6">
                        <SponsorStrip placement="footer" variant="compact" :title="$t('Our partners')" />
                    </div>
                </div>

                <div class="border-t border-line">
                    <div class="container-page flex flex-wrap items-center justify-between gap-4 py-5 text-xs text-muted">
                        <p>
                            &copy; {{ new Date().getFullYear() }} {{ $page.props.app.name }}
                            <span aria-hidden="true" class="mx-2">·</span>
                            <button type="button" class="hover:text-ink" @click="openCookieSettings">{{ $t('Cookie settings') }}</button>
                        </p>
                        <ul v-if="Object.keys($page.props.app.socialLinks).length" class="flex flex-wrap gap-5 tracking-[0.14em] uppercase">
                            <li v-for="(url, network) in $page.props.app.socialLinks" :key="network">
                                <a :href="url" target="_blank" rel="noopener noreferrer" class="hover:text-ink">{{ socialLabels[network] ?? network }}</a>
                            </li>
                        </ul>
                        <LocaleSwitcher />
                    </div>
                </div>
            </slot>
        </footer>
    </div>
</template>
