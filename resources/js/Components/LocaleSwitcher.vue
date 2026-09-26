<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Hidden while only one locale is enabled (config/contest.php → locales).
const page = usePage();
const locales = computed(() => page.props.locales ?? {});
const visible = computed(() => Object.keys(locales.value).length > 1);

function change(event) {
    router.post(route('locale.update'), { locale: event.target.value }, { preserveScroll: true });
}
</script>

<template>
    <label v-if="visible" class="inline-flex items-center gap-2 text-sm">
        <span class="sr-only">{{ $t('Language') }}</span>
        <select
            :value="page.props.locale"
            class="rounded-md border border-line bg-white px-2 py-1 text-sm"
            @change="change"
        >
            <option v-for="(name, code) in locales" :key="code" :value="code" :lang="code">{{ name }}</option>
        </select>
    </label>
</template>
