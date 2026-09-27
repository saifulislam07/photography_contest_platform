<script setup>
import { Link } from '@inertiajs/vue3';
import FaqList from '@/Components/Site/FaqList.vue';

defineProps({ faqGroups: { type: Array, default: () => [] } });
</script>

<template>
    <section v-if="faqGroups.length" class="container-page grid gap-10 py-20 md:py-32 lg:grid-cols-12">
        <div class="lg:col-span-4">
            <p class="eyebrow flex items-center gap-3 text-accent"><span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ $t('FAQ') }}</p>
            <h2 class="mt-3 font-serif text-4xl leading-[1.1] font-medium tracking-tight md:text-5xl">{{ $t('Questions?') }}</h2>
            <p class="mt-4 text-muted">{{ $t('Everything about entering, fees and rules.') }}</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <Link :href="route('faq')" class="btn border border-ink hover:bg-ink hover:text-white">{{ $t('All questions') }}</Link>
                <Link :href="route('contact')" class="btn text-ink underline underline-offset-4 hover:text-accent">{{ $t('Contact us') }}</Link>
            </div>
        </div>
        <div class="lg:col-span-7 lg:col-start-6">
            <!-- The teaser shows one flat list, whatever the groups. -->
            <FaqList :groups="[{ group: '', items: faqGroups.flatMap((group) => group.items) }]" :show-group-titles="false" />
        </div>
    </section>
</template>
