<script setup>
import { computed, ref } from 'vue';
import FaqList from '@/Components/Site/FaqList.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({ faqGroups: { type: Array, required: true } });

const query = ref('');

const stripTags = (html) => (html ?? '').replace(/<[^>]*>/g, ' ');

// Client-side search over questions and answers; groups without matches disappear.
const filtered = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return props.faqGroups;

    return props.faqGroups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => `${item.question} ${stripTags(item.answer)}`.toLowerCase().includes(q)),
        }))
        .filter((group) => group.items.length);
});

const resultCount = computed(() => filtered.value.reduce((sum, group) => sum + group.items.length, 0));
</script>

<template>
    <PublicLayout>
        <PageHeader :eyebrow="$t('Help')" :title="$t('Frequently asked questions')">
            <div class="mt-10 max-w-xl">
                <label for="faq-search" class="sr-only">{{ $t('Search questions') }}</label>
                <input
                    id="faq-search"
                    v-model="query"
                    type="search"
                    :placeholder="$t('Search questions…')"
                    class="w-full border-0 border-b border-ink bg-transparent px-0 py-3 text-lg placeholder:text-muted focus:border-accent focus:ring-0 focus:outline-none"
                />
                <p class="sr-only" aria-live="polite">{{ query ? $t(':count results', { count: resultCount }) : '' }}</p>
            </div>
        </PageHeader>

        <div class="container-page max-w-4xl py-14 md:py-20">
            <p v-if="!faqGroups.length" class="text-muted">{{ $t('No questions yet.') }}</p>
            <p v-else-if="!filtered.length" class="text-muted">
                {{ $t('No questions match your search.') }}
                <a :href="route('contact')" class="text-accent underline">{{ $t('Ask us directly') }}</a>
            </p>
            <FaqList v-else :groups="filtered" />
        </div>
    </PublicLayout>
</template>
