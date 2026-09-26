<script setup>
defineProps({ disabled: { type: Boolean, default: false } });
</script>

<template>
    <button
        type="submit"
        :disabled="disabled"
        class="inline-flex w-full items-center justify-center rounded-md bg-accent px-4 py-2.5 font-semibold text-white transition hover:bg-accent-dark focus:ring-2 focus:ring-accent/40 focus:outline-none disabled:opacity-60"
    >
        <slot />
    </button>
</template>
