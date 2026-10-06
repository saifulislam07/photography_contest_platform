<script setup>
import { Link } from '@inertiajs/vue3';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({ editions: { type: Array, required: true } });
</script>

<template>
    <PublicLayout>
        <PageHeader :eyebrow="$page.props.app.name" :title="$t('Archive')" :lead="$t('Every edition of the awards, with its winners, finalists and jury.')" />

        <section class="container-page py-14 md:py-20">
            <p v-if="!editions.length" class="text-muted">{{ $t('The first winners will appear here once the results are announced.') }}</p>

            <ul v-else class="grid gap-x-8 gap-y-16 md:grid-cols-2" role="list">
                <li v-for="(edition, i) in editions" :key="edition.year">
                    <Link :href="edition.url" class="group block">
                        <div class="overflow-hidden bg-line">
                            <GalleryPhoto
                                v-if="edition.cover"
                                :photo="edition.cover"
                                sizes="(min-width: 768px) 50vw, 100vw"
                                :eager="i === 0"
                                img-class="aspect-[3/2] w-full object-cover transition duration-500 group-hover:scale-[1.02]"
                            />
                            <div v-else class="aspect-[3/2]"></div>
                        </div>
                        <p class="mt-5 font-serif text-6xl leading-none font-medium tracking-tight group-hover:text-accent">{{ edition.year }}</p>
                        <p class="mt-2 text-lg">{{ edition.name }}</p>
                        <p class="mt-2 text-sm text-muted">
                            {{ $t(':n award winners', { n: edition.winnersCount }) }}
                            · {{ $t(':n in the gallery', { n: edition.finalistsCount }) }}
                            · {{ $t(':n categories', { n: edition.categoriesCount }) }}
                            <template v-if="edition.juryCount"> · {{ $t(':n jury members', { n: edition.juryCount }) }}</template>
                        </p>
                    </Link>
                </li>
            </ul>
        </section>
    </PublicLayout>
</template>
