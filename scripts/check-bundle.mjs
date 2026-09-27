// Fails when the production build contains more than one copy of @inertiajs/vue3.
// A second copy has its own, never-initialised page state: usePage().props is
// undefined there and pages crash in the browser (tests don't catch this).
// Run after `npm run build`.
import { readdirSync, readFileSync } from 'node:fs';

const dir = 'public/build/assets';
const marker = /deepMergeProps:[\w$]+\(\(\)=>/g; // usePage()'s accessor, once per copy

const copies = readdirSync(dir)
    .filter((file) => file.endsWith('.js'))
    .map((file) => ({ file, count: (readFileSync(`${dir}/${file}`, 'utf8').match(marker) ?? []).length }))
    .filter(({ count }) => count > 0);

const total = copies.reduce((sum, { count }) => sum + count, 0);

if (total !== 1) {
    console.error(`Expected exactly one bundled copy of @inertiajs/vue3, found ${total}:`, copies);
    process.exit(1);
}

console.log(`OK: @inertiajs/vue3 bundled once (${copies[0].file}).`);
