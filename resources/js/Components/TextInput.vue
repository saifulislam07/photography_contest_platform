<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({ type: [String, Number], default: '' });
const props = defineProps({ autofocus: { type: Boolean, default: false } });
const input = ref(null);

onMounted(() => {
    if (props.autofocus) input.value?.focus();
});

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <input
        ref="input"
        v-model="model"
        class="block w-full rounded-md border border-line bg-white px-3 py-2 text-ink shadow-sm focus:border-accent focus:ring-2 focus:ring-accent/30 focus:outline-none"
    />
</template>
