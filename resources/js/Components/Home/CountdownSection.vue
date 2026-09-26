<script setup>
import Countdown from '@/Components/Site/Countdown.vue';

defineProps({ countdown: { type: Object, default: null } });
</script>

<template>
    <section v-if="countdown" class="border-b border-line bg-white">
        <div class="mx-auto flex max-w-7xl flex-col items-start gap-6 px-4 py-10 md:flex-row md:items-center md:justify-between md:px-8">
            <Countdown :target="countdown.target" :timezone="$page.props.edition.timezone" :label="countdown.label" />
            <p class="max-w-sm text-sm text-muted">{{ $t('Times are shown in your timezone. Hover the date to see contest time.') }}</p>
        </div>
    </section>
</template>
