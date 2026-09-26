<script setup>
import { computed, nextTick, ref } from 'vue';

const model = defineModel({ type: String, default: '' });
const props = defineProps({
    countries: { type: Object, required: true }, // { BD: 'Bangladesh', ... }
    id: { type: String, default: 'country' },
});

const open = ref(false);
const query = ref('');
const active = ref(0);
const search = ref(null);

const options = computed(() => {
    const q = query.value.trim().toLowerCase();
    return Object.entries(props.countries)
        .map(([code, name]) => ({ code, name }))
        .filter(({ code, name }) => !q || name.toLowerCase().includes(q) || code.toLowerCase() === q);
});

const selectedName = computed(() => props.countries[model.value] ?? '');

async function toggle() {
    open.value = !open.value;
    if (open.value) {
        query.value = '';
        active.value = Math.max(0, options.value.findIndex((o) => o.code === model.value));
        await nextTick();
        search.value?.focus();
    }
}

function choose(option) {
    model.value = option.code;
    open.value = false;
}

function onKeydown(event) {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        active.value = Math.min(active.value + 1, options.value.length - 1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        active.value = Math.max(active.value - 1, 0);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        if (options.value[active.value]) choose(options.value[active.value]);
    } else if (event.key === 'Escape') {
        open.value = false;
    }
}
</script>

<template>
    <div class="relative">
        <button
            :id="id"
            type="button"
            class="flex w-full items-center justify-between rounded-md border border-line bg-white px-3 py-2 text-left shadow-sm focus:border-accent focus:ring-2 focus:ring-accent/30 focus:outline-none"
            aria-haspopup="listbox"
            :aria-expanded="open"
            @click="toggle"
        >
            <span :class="selectedName ? 'text-ink' : 'text-muted'">{{ selectedName || $t('Select your country') }}</span>
            <span aria-hidden="true" class="text-muted">&#9662;</span>
        </button>

        <div v-if="open" class="absolute z-20 mt-1 w-full rounded-md border border-line bg-white shadow-lg">
            <input
                ref="search"
                v-model="query"
                type="text"
                :placeholder="$t('Search countries...')"
                :aria-label="$t('Search countries')"
                class="w-full border-b border-line px-3 py-2 text-sm focus:outline-none"
                @keydown="onKeydown"
                @input="active = 0"
            />
            <ul role="listbox" class="max-h-60 overflow-y-auto py-1 text-sm">
                <li
                    v-for="(option, index) in options"
                    :key="option.code"
                    role="option"
                    :aria-selected="option.code === model"
                    class="cursor-pointer px-3 py-1.5"
                    :class="index === active ? 'bg-accent text-white' : 'hover:bg-gray-100'"
                    @mouseenter="active = index"
                    @mousedown.prevent="choose(option)"
                >
                    {{ option.name }}
                </li>
                <li v-if="!options.length" class="px-3 py-2 text-muted">{{ $t('No matches') }}</li>
            </ul>
        </div>
    </div>
</template>
