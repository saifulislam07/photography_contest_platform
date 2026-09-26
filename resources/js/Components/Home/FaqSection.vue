<script setup>
import FaqList from '@/Components/Site/FaqList.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';

defineProps({ faqGroups: { type: Array, default: () => [] } });
</script>

<template>
    <section v-if="faqGroups.length" class="mx-auto max-w-3xl px-4 py-16 md:py-24">
        <SectionHeading :title="$t('Questions?')" :link-href="route('faq')" :link-label="$t('All questions')" />
        <FaqList :groups="faqGroups" :show-group-titles="false" />
    </section>
</template>
