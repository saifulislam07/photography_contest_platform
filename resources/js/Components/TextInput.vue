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
        class="block w-full border border-line bg-white px-3.5 py-2.5 text-ink transition placeholder:text-muted focus:border-ink focus:ring-0 focus:outline-none"
    />
</template>
