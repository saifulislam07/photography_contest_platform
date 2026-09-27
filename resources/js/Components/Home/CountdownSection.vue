<script setup>
import Countdown from '@/Components/Site/Countdown.vue';

defineProps({ countdown: { type: Object, default: null } });
</script>

<template>
    <section v-if="countdown" class="border-b border-line bg-white">
        <div class="container-page flex flex-col gap-8 py-12 md:flex-row md:items-center md:justify-between md:py-16">
            <Countdown :target="countdown.target" :timezone="$page.props.edition.timezone" :label="countdown.label" />
            <div class="max-w-sm md:text-right">
                <p class="hidden font-serif text-2xl leading-snug md:block">{{ $page.props.edition.name }}</p>
                <p class="mt-2 text-sm text-muted">{{ $t('Times are shown in your timezone. Hover the date to see contest time.') }}</p>
            </div>
        </div>
    </section>
</template>
