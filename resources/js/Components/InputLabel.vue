<script setup>
defineProps({ value: { type: String, default: '' } });
</script>

<template>
    <label class="mb-1 block text-sm font-medium text-ink">
        <slot>{{ value }}</slot>
    </label>
</template>
