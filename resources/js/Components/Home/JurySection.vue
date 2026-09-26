<script setup>
import JuryCard from '@/Components/Site/JuryCard.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';

defineProps({ jury: { type: Array, default: () => [] } });
</script>

<template>
    <section v-if="jury.length" class="mx-auto max-w-7xl px-4 py-16 md:px-8 md:py-24">
        <SectionHeading :title="$t('The jury')" :eyebrow="$t('Judged by')" :link-href="route('jury')" :link-label="$t('Meet the jury')" />
        <div class="grid grid-cols-2 gap-8 sm:grid-cols-3 lg:grid-cols-4">
            <JuryCard v-for="member in jury" :key="member.id" :member="member" />
        </div>
    </section>
</template>
