<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import JustifiedGrid from '@/Components/Gallery/JustifiedGrid.vue';
import Lightbox from '@/Components/Gallery/Lightbox.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    edition: { type: Object, required: true },
    category: { type: Object, required: true },
    entries: { type: Array, required: true },
    others: { type: Array, required: true },
});

const items = computed(() => props.entries.filter((entry) => entry.photo).map((entry) => ({ photo: entry.photo, title: entry.title, entry })));
const open = ref(null);
const openAt = (i) => (open.value = items.value.findIndex((item) => item.entry === props.entries[i]));
</script>

<template>
    <PublicLayout>
        <PageHeader :eyebrow="edition.name" :title="category.name" :lead="category.isSeries ? $t('Winning series and finalists, each shown as a sequence.') : $t('Winners and finalists of this category.')">
            <p class="mt-6 text-sm">
                <Link :href="edition.url" class="text-muted underline-offset-4 hover:text-ink hover:underline">&larr; {{ $t('All winners :year', { year: edition.year }) }}</Link>
            </p>
        </PageHeader>

        <nav v-if="others.length > 1" class="border-b border-line" :aria-label="$t('Categories')">
            <div class="container-page flex gap-2 overflow-x-auto py-4 text-sm">
                <Link
                    v-for="other in others"
                    :key="other.slug"
                    :href="other.url"
                    class="shrink-0 border px-3 py-1.5 whitespace-nowrap"
                    :class="other.current ? 'border-ink bg-ink text-white' : 'border-line hover:border-ink'"
                    :aria-current="other.current ? 'page' : undefined"
                    preserve-scroll
                >{{ other.name }}</Link>
            </div>
        </nav>

        <section class="container-page py-12 md:py-16">
            <JustifiedGrid :entries="entries" :row-height="340" :eager-count="1" @open="openAt" />
        </section>

        <Lightbox v-model="open" :items="items" />
    </PublicLayout>
</template>
