<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import EntryCard from '@/Components/Entries/EntryCard.vue';
import InputError from '@/Components/InputError.vue';
import UserLayout from '@/Layouts/UserLayout.vue';

const props = defineProps({
    entries: { type: Array, required: true },
    statuses: { type: Array, required: true },
    acceptsSubmissions: { type: Boolean, default: false },
});

const page = usePage();
const categoryFilter = ref('');

const categories = computed(() => {
    const seen = new Map();
    props.entries.forEach((entry) => seen.set(entry.category.id, entry.category.name));
    return [...seen].map(([id, name]) => ({ id, name }));
});

const filtered = computed(() => props.entries.filter((entry) => !categoryFilter.value || entry.category.id === Number(categoryFilter.value)));

// Grouped by status, in workflow order; empty groups are hidden.
const groups = computed(() =>
    props.statuses
        .map((status) => ({ ...status, entries: filtered.value.filter((entry) => entry.status === status.value) }))
        .filter((group) => group.entries.length),
);

const cartErrors = computed(() => ['entry', 'images', 'category', 'account', 'edition', 'editing_declaration_accepted', 'title'].map((key) => page.props.errors?.[key]).filter(Boolean));
</script>

<template>
    <UserLayout>
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <h1 class="font-serif text-3xl font-semibold">{{ $t('My Entries') }}</h1>
            <Link v-if="acceptsSubmissions" :href="route('account.entries.create')" class="btn bg-ink text-white hover:bg-accent">+ {{ $t('New entry') }}</Link>
        </div>

        <div v-if="cartErrors.length" class="mb-6 border-l-2 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <InputError v-for="message in cartErrors" :key="message" :message="message" />
        </div>

        <div v-if="categories.length > 1" class="mb-6 flex items-center gap-3">
            <label for="category-filter" class="text-sm text-muted">{{ $t('Category') }}</label>
            <select id="category-filter" v-model="categoryFilter" class="border border-line bg-white px-3 py-2 text-sm focus:border-ink focus:outline-none">
                <option value="">{{ $t('All categories') }}</option>
                <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
            </select>
        </div>

        <div v-if="!entries.length" class="border border-dashed border-line bg-white p-10 text-center">
            <p class="font-serif text-2xl">{{ $t('No entries yet') }}</p>
            <p class="mx-auto mt-2 max-w-md text-muted">
                {{ acceptsSubmissions ? $t('Choose a category, upload your images and add the entry to your cart.') : $t('Entries are not being accepted right now.') }}
            </p>
            <Link v-if="acceptsSubmissions" :href="route('account.entries.create')" class="btn mt-6 bg-ink text-white hover:bg-accent">{{ $t('Create your first entry') }}</Link>
        </div>

        <div v-else class="space-y-10">
            <section v-for="group in groups" :key="group.value">
                <h2 class="mb-3 flex items-baseline gap-2 text-sm font-semibold tracking-wide text-muted uppercase">
                    {{ group.label }} <span class="font-normal tabular-nums">({{ group.entries.length }})</span>
                </h2>
                <div class="space-y-3">
                    <EntryCard v-for="entry in group.entries" :key="entry.id" :entry="entry" />
                </div>
            </section>
        </div>
    </UserLayout>
</template>
