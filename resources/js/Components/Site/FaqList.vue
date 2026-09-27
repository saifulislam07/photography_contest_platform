<script setup>
defineProps({
    groups: { type: Array, required: true },
    showGroupTitles: { type: Boolean, default: true },
});
</script>

<template>
    <div class="space-y-14">
        <section v-for="group in groups" :key="group.group" :id="showGroupTitles ? `faq-${group.group}` : undefined" class="scroll-mt-28">
            <h2 v-if="showGroupTitles" class="eyebrow mb-5 text-accent">{{ group.group }}</h2>
            <div class="border-t border-ink">
                <!-- Native <details>: keyboard and screen-reader friendly without JS. -->
                <details v-for="item in group.items" :key="item.id" class="group border-b border-line">
                    <summary class="flex cursor-pointer list-none items-start justify-between gap-6 py-5 font-serif text-lg leading-snug hover:text-accent md:text-xl [&::-webkit-details-marker]:hidden">
                        {{ item.question }}
                        <span class="relative mt-1.5 size-4 shrink-0" aria-hidden="true">
                            <span class="absolute top-1/2 left-0 h-px w-4 bg-current"></span>
                            <span class="absolute top-0 left-1/2 h-4 w-px bg-current transition-transform group-open:scale-y-0"></span>
                        </span>
                    </summary>
                    <div class="prose-content max-w-3xl pb-6 text-ink/75" v-html="item.answer" />
                </details>
            </div>
        </section>
    </div>
</template>
