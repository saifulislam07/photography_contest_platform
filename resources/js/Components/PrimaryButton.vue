<script setup>
defineProps({ disabled: { type: Boolean, default: false } });
</script>

<template>
    <button
        type="submit"
        :disabled="disabled"
        class="btn w-full bg-ink text-white hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:opacity-60"
    >
        <slot />
    </button>
</template>
