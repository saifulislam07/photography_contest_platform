<script setup>
import { computed } from 'vue';
import { formatDateTime } from '@/utils/dates';

// Phase dates in the visitor's timezone, with the edition timezone alongside.
const props = defineProps({
    timeline: { type: Array, required: true },
    timezone: { type: String, required: true },
    onlyEntryPhases: { type: Boolean, default: false },
});

const rows = computed(() => (props.onlyEntryPhases ? props.timeline.filter((row) => row.acceptsSubmissions) : props.timeline));
const isPast = (row) => row.endsAt && new Date(row.endsAt) < new Date();
</script>

<template>
    <div class="overflow-x-auto border-t border-ink">
        <table class="min-w-full text-left">
            <caption class="sr-only">{{ $t('Contest timeline') }}</caption>
            <thead class="eyebrow text-muted">
                <tr class="border-b border-line">
                    <th scope="col" class="py-4 pr-4 font-semibold">{{ $t('Phase') }}</th>
                    <th scope="col" class="py-4 pr-4 font-semibold">
                        <span class="sm:hidden">{{ $t('Dates (your time)') }}</span><span class="hidden sm:inline">{{ $t('Starts (your time)') }}</span>
                    </th>
                    <th scope="col" class="hidden py-4 pr-4 font-semibold sm:table-cell">{{ $t('Ends (your time)') }}</th>
                    <th scope="col" class="hidden py-4 font-semibold lg:table-cell">{{ $t('Contest time (:zone)', { zone: timezone }) }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.phase" class="border-b border-line" :class="isPast(row) ? 'text-muted' : ''">
                    <th scope="row" class="py-5 pr-4 align-top font-normal">
                        <span class="flex items-center gap-3 font-serif text-lg sm:text-xl">
                            <span class="size-2 shrink-0 rounded-full" :class="row.current ? 'bg-accent ring-4 ring-accent/15' : isPast(row) ? 'bg-line' : 'border border-ink'" aria-hidden="true"></span>
                            {{ row.label }}
                        </span>
                        <span v-if="row.current" class="eyebrow mt-1 ml-5 block text-accent">{{ $t('Now') }}</span>
                    </th>
                    <td class="py-5 pr-4 align-top text-sm sm:whitespace-nowrap">
                        <time :datetime="row.startsAt">{{ formatDateTime(row.startsAt) }}</time>
                        <span v-if="row.endsAt" class="mt-1 block text-muted sm:hidden">– {{ formatDateTime(row.endsAt) }}</span>
                    </td>
                    <td class="hidden py-5 pr-4 align-top text-sm whitespace-nowrap sm:table-cell">
                        <time v-if="row.endsAt" :datetime="row.endsAt">{{ formatDateTime(row.endsAt) }}</time>
                        <span v-else class="text-muted">—</span>
                    </td>
                    <td class="hidden py-5 align-top text-sm text-muted lg:table-cell">
                        {{ formatDateTime(row.startsAt, { timeZone: timezone }) }}
                        <template v-if="row.endsAt"> – {{ formatDateTime(row.endsAt, { timeZone: timezone }) }}</template>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
