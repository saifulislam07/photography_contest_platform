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
</script>

<template>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="min-w-full text-left text-sm">
            <caption class="sr-only">{{ $t('Contest timeline') }}</caption>
            <thead class="border-b border-line bg-gray-50 text-xs tracking-wide text-muted uppercase">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ $t('Phase') }}</th>
                    <th scope="col" class="px-4 py-3">{{ $t('Starts (your time)') }}</th>
                    <th scope="col" class="px-4 py-3">{{ $t('Ends (your time)') }}</th>
                    <th scope="col" class="hidden px-4 py-3 md:table-cell">{{ $t('Contest time (:zone)', { zone: timezone }) }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                <tr v-for="row in rows" :key="row.phase" :class="row.current ? 'bg-accent/5' : ''">
                    <th scope="row" class="px-4 py-3 font-semibold">
                        {{ row.label }}
                        <span v-if="row.current" class="ml-2 rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-white">{{ $t('Now') }}</span>
                    </th>
                    <td class="px-4 py-3"><time :datetime="row.startsAt">{{ formatDateTime(row.startsAt) }}</time></td>
                    <td class="px-4 py-3">
                        <time v-if="row.endsAt" :datetime="row.endsAt">{{ formatDateTime(row.endsAt) }}</time>
                        <span v-else class="text-muted">—</span>
                    </td>
                    <td class="hidden px-4 py-3 text-muted md:table-cell">
                        {{ formatDateTime(row.startsAt, { timeZone: timezone }) }}
                        <template v-if="row.endsAt"> – {{ formatDateTime(row.endsAt, { timeZone: timezone }) }}</template>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
