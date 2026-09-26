<template>
    <!-- Phase 21 replaces this placeholder with the real winners teaser. -->
    <section id="winners" class="scroll-mt-20 bg-ink text-white">
        <div class="mx-auto max-w-7xl px-4 py-20 md:px-8 md:py-28">
            <p class="text-sm font-semibold tracking-widest text-white/70 uppercase">{{ $page.props.edition?.name }}</p>
            <h1 class="mt-4 font-serif text-4xl font-bold md:text-6xl">{{ $t('The winners') }}</h1>
            <p class="mt-6 max-w-2xl text-lg text-white/80">
                {{ $t('The winning images will be showcased here. Thank you to every photographer who took part.') }}
            </p>
        </div>
    </section>
</template>
