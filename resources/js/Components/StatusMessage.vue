<script setup>
defineProps({ message: { type: String, default: '' } });
</script>

<template>
    <div
        v-if="message"
        class="mb-4 border-l-2 border-green-700 bg-green-50 px-4 py-3 text-sm text-green-900"
        role="status"
    >
        {{ message }}
    </div>
</template>
