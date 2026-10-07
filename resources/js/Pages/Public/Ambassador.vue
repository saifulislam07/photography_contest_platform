<script setup>
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

// An ambassador's page (Phase 24): their photo and words, and the way in.
defineProps({
    ambassador: { type: Object, required: true },
    signedIn: { type: Boolean, default: false },
});
</script>

<template>
    <PublicLayout>
        <section class="border-b border-line">
            <div class="container-page grid items-center gap-10 py-14 md:grid-cols-2 md:py-24">
                <div class="order-2 md:order-1">
                    <p class="eyebrow flex items-center gap-3 text-accent"><span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ $t('Ambassador') }} · {{ $page.props.app.name }}</p>
                    <h1 class="mt-5 font-serif text-5xl leading-[1.05] font-medium tracking-tight md:text-7xl">{{ ambassador.headline || $t(':name invites you', { name: ambassador.name }) }}</h1>
                    <blockquote v-if="ambassador.quote" class="mt-8 border-l-2 border-accent pl-5 font-serif text-2xl leading-relaxed text-ink/85 italic">“{{ ambassador.quote }}”</blockquote>
                    <p class="mt-4 pl-5 text-muted">— {{ ambassador.name }}<template v-if="ambassador.country">, {{ ambassador.country }}</template></p>

                    <div class="mt-10 flex flex-wrap items-center gap-4">
                        <Link v-if="!signedIn" :href="route('register')" class="btn bg-ink px-8 text-white hover:bg-accent">{{ $t('Create your account') }}</Link>
                        <Link v-else :href="route('account.entries.create')" class="btn bg-ink px-8 text-white hover:bg-accent">{{ $t('Start an entry') }}</Link>
                        <Link :href="route('categories.index')" class="border-b border-ink pb-0.5 text-sm hover:border-accent hover:text-accent">{{ $t('See the categories') }}</Link>
                    </div>
                    <p v-if="ambassador.discount && !signedIn" class="mt-4 text-sm">{{ $t('Sign up through this page and get :discount% off your first entries.', { discount: ambassador.discount }) }}</p>
                </div>
                <div class="order-1 md:order-2">
                    <img v-if="ambassador.photo" :src="ambassador.photo" :alt="ambassador.name" class="aspect-[4/5] w-full object-cover" fetchpriority="high" />
                    <div v-else class="flex aspect-[4/5] items-center justify-center bg-line font-serif text-7xl text-ink/30">{{ ambassador.name.charAt(0) }}</div>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
