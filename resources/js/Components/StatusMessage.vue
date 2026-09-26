<script setup>
defineProps({ message: { type: String, default: '' } });
</script>

<template>
    <div
        v-if="message"
        class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
        role="status"
    >
        {{ message }}
    </div>
</template>
