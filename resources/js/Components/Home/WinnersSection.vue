<template>
    <!-- Phase 21 replaces this placeholder with the real winners teaser. -->
    <section id="winners" class="scroll-mt-20 border-b border-line">
        <div class="container-page py-24 md:py-40">
            <p class="eyebrow flex items-center gap-3 text-accent"><span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ $page.props.edition?.name }}</p>
            <h1 class="mt-5 font-serif text-5xl leading-[1.02] font-medium tracking-tight md:text-8xl">{{ $t('The winners') }}</h1>
            <p class="mt-8 max-w-2xl text-lg text-muted md:text-xl">
                {{ $t('The winning images will be showcased here. Thank you to every photographer who took part.') }}
            </p>
        </div>
    </section>
</template>
