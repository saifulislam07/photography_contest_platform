<script setup>
// Page title block. With `image` it becomes a full-bleed photo header.
defineProps({
    title: { type: String, required: true },
    lead: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
    image: { type: String, default: '' },
});
</script>

<template>
    <header v-if="image" class="relative isolate flex min-h-88 items-end overflow-hidden bg-ink text-white md:min-h-120">
        <img :src="image" alt="" class="absolute inset-0 -z-10 size-full object-cover" fetchpriority="high" />
        <div class="absolute inset-0 -z-10 bg-linear-to-t from-black/75 via-black/25 to-black/10" aria-hidden="true"></div>
        <div class="container-page pt-24 pb-10 md:pb-14">
            <p v-if="eyebrow" class="eyebrow text-white/80">{{ eyebrow }}</p>
            <h1 class="mt-3 max-w-4xl font-serif text-4xl leading-[1.05] font-medium tracking-tight sm:text-5xl md:text-7xl">{{ title }}</h1>
            <p v-if="lead" class="mt-5 max-w-2xl text-lg text-white/85">{{ lead }}</p>
            <slot />
        </div>
    </header>
    <header v-else class="border-b border-line">
        <div class="container-page py-14 md:py-24">
            <p v-if="eyebrow" class="eyebrow flex items-center gap-3 text-accent">
                <span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ eyebrow }}
            </p>
            <h1 class="mt-4 max-w-4xl font-serif text-5xl leading-[1.05] font-medium tracking-tight md:text-7xl">{{ title }}</h1>
            <p v-if="lead" class="mt-6 max-w-2xl text-lg text-muted md:text-xl">{{ lead }}</p>
            <slot />
        </div>
    </header>
</template>
