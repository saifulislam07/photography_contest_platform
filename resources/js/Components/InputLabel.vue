<script setup>
defineProps({ value: { type: String, default: '' } });
</script>

<template>
    <label class="mb-1.5 block text-[13px] font-medium text-ink">
        <slot>{{ value }}</slot>
    </label>
</template>
