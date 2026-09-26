<script setup>
defineProps({ message: { type: String, default: '' } });
</script>

<template>
    <p v-if="message" class="mt-1 text-sm text-accent" role="alert">{{ message }}</p>
</template>
