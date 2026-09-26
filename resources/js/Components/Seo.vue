<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Renders the server-built SeoData (props.seo) into <head>. The head-key values match
// the data-inertia keys in resources/views/partials/seo-head.blade.php, so the
// server-rendered tags are replaced in place on client-side navigation.
const seo = computed(() => usePage().props.seo);
</script>

<template>
    <Head v-if="seo" :title="seo.title">
        <meta v-if="seo.description" head-key="description" name="description" :content="seo.description" />
        <meta head-key="robots" name="robots" :content="seo.robots" />
        <link head-key="canonical" rel="canonical" :href="seo.canonical" />

        <meta head-key="og:type" property="og:type" :content="seo.type" />
        <meta head-key="og:site_name" property="og:site_name" :content="seo.siteName" />
        <meta head-key="og:title" property="og:title" :content="seo.title" />
        <meta v-if="seo.description" head-key="og:description" property="og:description" :content="seo.description" />
        <meta head-key="og:url" property="og:url" :content="seo.canonical" />
        <meta head-key="og:locale" property="og:locale" :content="seo.locale" />
        <meta v-if="seo.image" head-key="og:image" property="og:image" :content="seo.image" />
        <meta
            v-if="seo.publishedTime"
            head-key="article:published_time"
            property="article:published_time"
            :content="seo.publishedTime"
        />

        <meta head-key="twitter:card" name="twitter:card" :content="seo.twitterCard" />
        <meta head-key="twitter:title" name="twitter:title" :content="seo.title" />
        <meta v-if="seo.description" head-key="twitter:description" name="twitter:description" :content="seo.description" />
        <meta v-if="seo.image" head-key="twitter:image" name="twitter:image" :content="seo.image" />

        <link
            v-for="(href, hreflang) in seo.alternates"
            :key="hreflang"
            :head-key="`alternate-${hreflang}`"
            rel="alternate"
            :hreflang="hreflang"
            :href="href"
        />
    </Head>
</template>
