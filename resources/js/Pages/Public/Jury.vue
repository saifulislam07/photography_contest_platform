<script setup>
import JuryCard from '@/Components/Site/JuryCard.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({ jury: { type: Array, required: true } });
</script>

<template>
    <PublicLayout>
        <PageHeader :eyebrow="$page.props.edition?.name" :title="$t('The jury')" :lead="$t('Every image is judged blind: the jury never sees who made it.')" />

        <section class="container-page py-14 md:py-20">
            <p v-if="!jury.length" class="text-muted">{{ $t('The jury will be announced soon.') }}</p>
            <div v-else class="grid gap-x-6 gap-y-16 sm:grid-cols-2 lg:grid-cols-3">
                <JuryCard v-for="member in jury" :key="member.id" :member="member" with-bio />
            </div>
        </section>
    </PublicLayout>
</template>
