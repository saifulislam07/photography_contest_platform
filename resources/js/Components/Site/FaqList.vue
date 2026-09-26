<script setup>
defineProps({
    groups: { type: Array, required: true },
    showGroupTitles: { type: Boolean, default: true },
});
</script>

<template>
    <div class="space-y-10">
        <section v-for="group in groups" :key="group.group">
            <h2 v-if="showGroupTitles" class="mb-4 font-serif text-2xl font-bold">{{ group.group }}</h2>
            <div class="divide-y divide-line rounded-xl border border-line bg-white">
                <!-- Native <details>: keyboard and screen-reader friendly without JS. -->
                <details v-for="item in group.items" :key="item.id" class="group px-5 py-4">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold">
                        {{ item.question }}
                        <span class="text-xl text-muted transition group-open:rotate-45" aria-hidden="true">+</span>
                    </summary>
                    <div class="prose-content mt-3 text-muted" v-html="item.answer" />
                </details>
            </div>
        </section>
    </div>
</template>
