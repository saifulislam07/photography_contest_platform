<script setup>
import JuryCard from '@/Components/Site/JuryCard.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';

defineProps({ jury: { type: Array, default: () => [] } });
</script>

<template>
    <section v-if="jury.length" class="container-page py-20 md:py-32">
        <SectionHeading
            :title="$t('The jury')"
            :eyebrow="$t('Judged by')"
            :lead="$t('Every image is judged blind — without names or any personal details.')"
            :link-href="route('jury')"
            :link-label="$t('Meet the jury')"
        />
        <div class="grid grid-cols-2 gap-x-4 gap-y-10 sm:grid-cols-3 md:gap-x-6 lg:grid-cols-4">
            <JuryCard v-for="member in jury" :key="member.id" :member="member" />
        </div>
    </section>
</template>
