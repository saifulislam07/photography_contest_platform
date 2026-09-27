import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import path from 'node:path';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin.css', 'resources/js/admin.js'],
            refresh: true,
            fonts: [
                bunny('Inter', { weights: [400, 500, 600, 700] }),
                bunny('Playfair Display', { weights: [600, 700] }),
            ],
        }),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
            'ziggy-js': path.resolve(__dirname, 'vendor/tightenco/ziggy'),
        },
    },
    build: {
        rolldownOptions: {
            output: {
                // Keep Inertia (and what it pulls in) and Vue in ONE shared chunk. Without this,
                // Rolldown duplicated @inertiajs/vue3 into a lazy page chunk; that second copy's
                // page state was never initialised, so usePage().props was undefined and every
                // public page failed to render in the browser.
                codeSplitting: {
                    groups: [
                        {
                            name: 'vendor-inertia',
                            test: /node_modules[\\/](@inertiajs|laravel-precognition|@vue|vue)[\\/]/,
                            priority: 10,
                        },
                    ],
                },
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
