<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import Sortable from 'sortablejs';
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import InputError from '@/Components/InputError.vue';
import PhotoUploader from '@/Components/PhotoUploader.vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { api } from '@/utils/uploadApi';

/**
 * Entry builder: category → images → details (drag to reorder a series) → declarations.
 * Business rules are enforced on the server (EntryRules); this page only guides.
 */
const props = defineProps({
    entry: { type: Object, default: null },
    categories: { type: Array, required: true },
    preselect: { type: Number, default: null },
    available: { type: Object, default: () => ({}) },
    blockers: { type: Array, default: () => [] },
});

const editing = computed(() => props.entry !== null);
// After submission only titles and captions may change (if the edition allows it).
const imagesLocked = computed(() => editing.value && !['draft', 'in_cart'].includes(props.entry.status));

const steps = ['Category', 'Images', 'Details', 'Declarations'];
const step = ref(editing.value || props.preselect ? 2 : 1);
const categoryId = ref(props.entry?.category.id ?? (props.categories.some((c) => c.id === props.preselect) ? props.preselect : null));
const category = computed(() => props.categories.find((c) => c.id === categoryId.value) ?? null);
if (!category.value) step.value = 1;

const images = ref(
    (props.entry?.images ?? []).map((image) => ({
        uploadId: image.uploadId,
        thumbUrl: image.thumbUrl,
        title: image.title ?? '',
        caption: image.caption ?? '',
        location: image.location ?? '',
        takenAt: image.takenAt ?? '',
        width: image.width,
        height: image.height,
    })),
);

// Processed uploads for each category that are not used in another entry.
const uploadsByCategory = reactive({ ...props.available });
const loadingUploads = ref(false);
const uploadError = ref('');

async function loadUploads(id) {
    if (!id || uploadsByCategory[id]) return;
    loadingUploads.value = true;
    try {
        const { uploads } = await api('GET', route('account.entries.available', id));
        uploadsByCategory[id] = uploads;
    } catch (error) {
        uploadError.value = error.message;
    } finally {
        loadingUploads.value = false;
    }
}
watch(categoryId, loadUploads, { immediate: true });

const selectedIds = computed(() => images.value.map((image) => image.uploadId));
const unusedUploads = computed(() => (uploadsByCategory[categoryId.value] ?? []).filter((upload) => !selectedIds.value.includes(upload.id)));
const roomLeft = computed(() => (category.value ? category.value.maxImages - images.value.length : 0));

function addImage(upload) {
    if (roomLeft.value <= 0 || selectedIds.value.includes(upload.id)) return;
    images.value.push({
        uploadId: upload.id,
        thumbUrl: upload.thumbUrl,
        title: '',
        caption: '',
        location: '',
        takenAt: upload.takenAt ?? '',
        width: upload.width,
        height: upload.height,
    });
}

function removeImage(index) {
    images.value.splice(index, 1);
}

// A freshly processed upload goes straight into the entry (and the picker list).
function onProcessed(upload) {
    const shaped = { id: upload.id, originalName: upload.originalName, thumbUrl: upload.thumbUrl, width: upload.width, height: upload.height, takenAt: null };
    uploadsByCategory[categoryId.value] = [shaped, ...(uploadsByCategory[categoryId.value] ?? []).filter((u) => u.id !== upload.id)];
    addImage(shaped);
}

function move(index, delta) {
    const target = index + delta;
    if (target < 0 || target >= images.value.length) return;
    const [item] = images.value.splice(index, 1);
    images.value.splice(target, 0, item);
}

// Drag to reorder (series). Sortable moves DOM nodes; we mirror the move in the array.
const sortableList = ref(null);
let sortable = null;
watch([sortableList, step], async () => {
    await nextTick();
    sortable?.destroy();
    sortable = null;
    if (sortableList.value && !imagesLocked.value && category.value?.type === 'series') {
        sortable = Sortable.create(sortableList.value, {
            handle: '[data-drag-handle]',
            animation: 150,
            onEnd: ({ item, from, oldIndex, newIndex }) => {
                // Put the node back where Vue expects it, then let Vue re-render from the array.
                from.removeChild(item);
                from.insertBefore(item, from.children[oldIndex] ?? null);
                move(oldIndex, newIndex - oldIndex);
            },
        });
    }
});
onBeforeUnmount(() => sortable?.destroy());

const form = useForm({
    title: props.entry?.title ?? '',
    statement: props.entry?.statement ?? '',
    ai_declaration: props.entry?.aiDeclaration ?? 'none',
    editing_declaration_accepted: props.entry?.editingDeclarationAccepted ?? false,
});

const imageCountOk = computed(() => category.value && images.value.length >= category.value.minImages && images.value.length <= category.value.maxImages);
const canGoTo = (target) => {
    if (target >= 2 && !category.value) return false;
    if (target >= 3 && images.value.length === 0) return false;
    return true;
};
const alreadyCounted = computed(() => ['in_cart', 'submitted'].includes(props.entry?.status));
const noAllowance = computed(() => category.value && category.value.remaining <= 0 && !alreadyCounted.value);

function chooseCategory(option) {
    if (editing.value) return;
    if (option.id !== categoryId.value) images.value = [];
    categoryId.value = option.id;
    step.value = 2;
}

function submit(addToCart) {
    const payload = {
        ...form.data(),
        images: images.value.map((image) => ({
            upload_id: image.uploadId,
            title: image.title || null,
            caption: image.caption || null,
            location: image.location || null,
            taken_at: image.takenAt || null,
        })),
        add_to_cart: addToCart,
        ...(editing.value ? {} : { category_id: categoryId.value }),
    };

    form.transform(() => payload);
    const options = { preserveScroll: true, onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }) };
    editing.value ? form.put(route('account.entries.update', props.entry.id), options) : form.post(route('account.entries.store'), options);
}

const generalErrors = computed(() => ['edition', 'account', 'category', 'images', 'entry'].map((key) => form.errors[key]).filter(Boolean));
const imageError = (index, field) => form.errors[`images.${index}.${field}`];
const megabytes = (bytes) => Math.round(bytes / 1024 / 1024);
</script>

<template>
    <UserLayout>
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <Link :href="route('account.entries.index')" class="text-sm text-muted hover:text-ink">&larr; {{ $t('My Entries') }}</Link>
                <h1 class="mt-2 font-serif text-3xl font-semibold">
                    {{ editing ? $t('Edit entry') : $t('New entry') }}
                    <span v-if="editing" class="ml-2 align-middle font-mono text-base font-normal text-muted">{{ entry.code }}</span>
                </h1>
            </div>
        </div>

        <!-- Account problems stop everything -->
        <div v-if="blockers.length" class="mb-6 space-y-2">
            <div v-for="blocker in blockers" :key="blocker.message" class="flex flex-wrap items-center justify-between gap-3 border-l-2 border-amber-600 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <span>{{ blocker.message }}</span>
                <Link :href="blocker.href" class="font-semibold underline">{{ blocker.action }}</Link>
            </div>
        </div>

        <div v-if="generalErrors.length" class="mb-6 border-l-2 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <p v-for="message in generalErrors" :key="message">{{ message }}</p>
        </div>

        <!-- Stepper -->
        <ol class="mb-8 grid grid-cols-4 gap-2 text-xs sm:text-sm" :aria-label="$t('Steps')">
            <li v-for="(label, index) in steps" :key="label">
                <button
                    type="button"
                    class="w-full border-t-2 pt-2 text-left transition disabled:cursor-not-allowed"
                    :class="step === index + 1 ? 'border-ink font-semibold text-ink' : step > index + 1 ? 'border-accent text-ink' : 'border-line text-muted'"
                    :disabled="!canGoTo(index + 1) || (editing && index === 0)"
                    :aria-current="step === index + 1 ? 'step' : undefined"
                    @click="step = index + 1"
                >
                    <span class="tabular-nums">{{ index + 1 }}.</span> {{ $t(label) }}
                </button>
            </li>
        </ol>

        <!-- 1. Category -->
        <section v-if="step === 1">
            <p v-if="!categories.length" class="border border-dashed border-line bg-white p-8 text-center text-muted">
                {{ $t('Entries are not being accepted right now.') }}
            </p>
            <div v-else class="grid gap-4 sm:grid-cols-2">
                <button
                    v-for="option in categories"
                    :key="option.id"
                    type="button"
                    class="group flex flex-col items-stretch border bg-white p-5 text-left transition hover:border-ink"
                    :class="option.id === categoryId ? 'border-ink ring-1 ring-ink' : 'border-line'"
                    @click="chooseCategory(option)"
                >
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="font-serif text-xl">{{ option.name }}</h2>
                        <span class="shrink-0 text-xs text-muted">{{ option.typeLabel }}</span>
                    </div>
                    <ul class="mt-3 space-y-1 text-sm text-muted">
                        <li v-if="option.type === 'series'">{{ $t(':min to :max images per series', { min: option.minImages, max: option.maxImages }) }}</li>
                        <li>{{ $t('Long edge at least :px px', { px: option.upload.minLongEdgePx }) }} · {{ $t('up to :mb MB', { mb: megabytes(option.upload.maxFileBytes) }) }}</li>
                        <li v-if="option.isMonochrome">{{ $t('Monochrome only') }}</li>
                    </ul>
                    <p class="mt-auto pt-4 text-sm font-medium" :class="option.remaining > 0 ? 'text-ink' : 'text-accent'">
                        {{ option.remaining > 0 ? $t(':left of :max entries left', { left: option.remaining, max: option.maxEntries }) : $t('Limit reached — you can still save drafts') }}
                    </p>
                </button>
            </div>
        </section>

        <!-- 2. Images -->
        <section v-if="step === 2 && category" class="space-y-8">
            <div>
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="font-serif text-2xl">{{ category.name }}</h2>
                    <p class="text-sm text-muted">
                        {{ category.type === 'series' ? $t(':count of :min–:max images', { count: images.length, min: category.minImages, max: category.maxImages }) : $t(':count of 1 image', { count: images.length }) }}
                    </p>
                </div>

                <ul v-if="images.length" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <li v-for="(image, index) in images" :key="image.uploadId" class="relative bg-stone">
                        <img v-if="image.thumbUrl" :src="image.thumbUrl" alt="" class="aspect-square w-full object-cover" />
                        <div v-else class="aspect-square w-full" />
                        <span v-if="category.type === 'series'" class="absolute top-2 left-2 bg-white/90 px-1.5 text-xs tabular-nums">{{ index + 1 }}</span>
                        <button
                            v-if="!imagesLocked"
                            type="button"
                            class="absolute top-2 right-2 bg-white/90 px-2 py-0.5 text-xs hover:bg-white"
                            :aria-label="$t('Remove image')"
                            @click="removeImage(index)"
                        >
                            {{ $t('Remove') }}
                        </button>
                    </li>
                </ul>
                <p v-else class="mt-4 border border-dashed border-line bg-white p-6 text-center text-sm text-muted">{{ $t('No images yet. Upload new ones or choose from your uploads below.') }}</p>
            </div>

            <template v-if="!imagesLocked">
                <div v-if="roomLeft > 0">
                    <h3 class="mb-3 font-semibold">{{ $t('Upload new images') }}</h3>
                    <PhotoUploader :key="category.id" :category-id="category.id" :rules="category.upload" :max-files="category.maxImages" @processed="onProcessed" />
                </div>

                <div>
                    <h3 class="mb-3 font-semibold">{{ $t('Your uploads for this category') }}</h3>
                    <p v-if="loadingUploads" class="text-sm text-muted">{{ $t('Loading…') }}</p>
                    <p v-else-if="uploadError" class="text-sm text-accent">{{ uploadError }}</p>
                    <p v-else-if="!unusedUploads.length" class="text-sm text-muted">{{ $t('Uploaded images that are not in an entry appear here.') }}</p>
                    <ul v-else class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                        <li v-for="upload in unusedUploads" :key="upload.id">
                            <button type="button" class="group relative block w-full bg-stone disabled:opacity-40" :disabled="roomLeft <= 0" :title="upload.originalName" @click="addImage(upload)">
                                <img v-if="upload.thumbUrl" :src="upload.thumbUrl" alt="" class="aspect-square w-full object-cover" />
                                <span class="absolute inset-0 grid place-items-center bg-ink/50 text-xs font-semibold text-white opacity-0 transition group-hover:opacity-100">{{ $t('Add') }}</span>
                            </button>
                        </li>
                    </ul>
                </div>
            </template>
            <p v-else class="text-sm text-muted">{{ $t('Images of a submitted entry cannot be replaced or reordered.') }}</p>

            <div class="flex justify-between border-t border-line pt-6">
                <button v-if="!editing" type="button" class="btn border border-line bg-white hover:border-ink" @click="step = 1">&larr; {{ $t('Category') }}</button>
                <span v-else />
                <button type="button" class="btn bg-ink text-white hover:bg-accent disabled:opacity-40" :disabled="!images.length" @click="step = 3">{{ $t('Details') }} &rarr;</button>
            </div>
        </section>

        <!-- 3. Details -->
        <section v-if="step === 3 && category" class="space-y-8">
            <div class="grid gap-5 bg-white p-5 sm:p-6">
                <div>
                    <label for="entry-title" class="mb-1.5 block text-sm font-medium">
                        {{ category.type === 'series' ? $t('Series title') : $t('Title') }}
                        <span v-if="category.type !== 'series'" class="font-normal text-muted">({{ $t('optional') }})</span>
                    </label>
                    <input id="entry-title" v-model="form.title" type="text" maxlength="200" class="block w-full border border-line px-3.5 py-2.5 focus:border-ink focus:outline-none" />
                    <InputError :message="form.errors.title" />
                </div>
                <div v-if="category.type === 'series'">
                    <label for="entry-statement" class="mb-1.5 block text-sm font-medium">{{ $t('Statement') }} <span class="font-normal text-muted">({{ $t('optional') }})</span></label>
                    <textarea id="entry-statement" v-model="form.statement" rows="5" maxlength="3000" class="block w-full border border-line px-3.5 py-2.5 focus:border-ink focus:outline-none" :placeholder="$t('What is the story of this series?')" />
                    <p class="mt-1 text-xs text-muted">{{ form.statement.length }}/3000</p>
                    <InputError :message="form.errors.statement" />
                </div>
            </div>

            <div>
                <div class="mb-3 flex items-baseline justify-between gap-3">
                    <h2 class="font-semibold">{{ $t('Images') }}</h2>
                    <p v-if="category.type === 'series' && !imagesLocked" class="text-xs text-muted">{{ $t('Drag to change the order of your series.') }}</p>
                </div>
                <ol ref="sortableList" class="space-y-3">
                    <li v-for="(image, index) in images" :key="image.uploadId" class="grid gap-4 bg-white p-4 sm:grid-cols-[auto_1fr]">
                        <div class="flex items-start gap-3">
                            <button
                                v-if="category.type === 'series' && !imagesLocked"
                                type="button"
                                data-drag-handle
                                class="mt-1 cursor-grab text-muted hover:text-ink active:cursor-grabbing"
                                :aria-label="$t('Drag to reorder')"
                            >
                                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" d="M9 6h.01M9 12h.01M9 18h.01M15 6h.01M15 12h.01M15 18h.01" /></svg>
                            </button>
                            <div class="w-28 shrink-0 bg-stone">
                                <img v-if="image.thumbUrl" :src="image.thumbUrl" alt="" class="aspect-square w-full object-cover" />
                            </div>
                            <div v-if="category.type === 'series'" class="flex flex-col gap-1">
                                <span class="font-serif text-lg tabular-nums">{{ String(index + 1).padStart(2, '0') }}</span>
                                <template v-if="!imagesLocked">
                                    <button type="button" class="text-xs text-muted hover:text-ink disabled:opacity-30" :disabled="index === 0" :aria-label="$t('Move up')" @click="move(index, -1)">&uarr;</button>
                                    <button type="button" class="text-xs text-muted hover:text-ink disabled:opacity-30" :disabled="index === images.length - 1" :aria-label="$t('Move down')" @click="move(index, 1)">&darr;</button>
                                </template>
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label :for="`img-title-${index}`" class="mb-1 block text-xs font-medium">{{ $t('Image title') }}</label>
                                <input :id="`img-title-${index}`" v-model="image.title" type="text" maxlength="200" class="block w-full border border-line px-3 py-2 text-sm focus:border-ink focus:outline-none" />
                                <InputError :message="imageError(index, 'title')" />
                            </div>
                            <div>
                                <label :for="`img-location-${index}`" class="mb-1 block text-xs font-medium">{{ $t('Location') }}</label>
                                <input :id="`img-location-${index}`" v-model="image.location" type="text" maxlength="200" class="block w-full border border-line px-3 py-2 text-sm focus:border-ink focus:outline-none" />
                            </div>
                            <div class="sm:col-span-2">
                                <label :for="`img-caption-${index}`" class="mb-1 block text-xs font-medium">{{ $t('Caption') }}</label>
                                <textarea :id="`img-caption-${index}`" v-model="image.caption" rows="2" maxlength="1000" class="block w-full border border-line px-3 py-2 text-sm focus:border-ink focus:outline-none" />
                            </div>
                            <div>
                                <label :for="`img-date-${index}`" class="mb-1 block text-xs font-medium">{{ $t('Date taken') }}</label>
                                <input :id="`img-date-${index}`" v-model="image.takenAt" type="date" class="block w-full border border-line px-3 py-2 text-sm focus:border-ink focus:outline-none" />
                                <InputError :message="imageError(index, 'taken_at')" />
                            </div>
                        </div>
                    </li>
                </ol>
            </div>

            <div class="flex justify-between border-t border-line pt-6">
                <button type="button" class="btn border border-line bg-white hover:border-ink" @click="step = 2">&larr; {{ $t('Images') }}</button>
                <button type="button" class="btn bg-ink text-white hover:bg-accent" @click="step = 4">{{ $t('Declarations') }} &rarr;</button>
            </div>
        </section>

        <!-- 4. Declarations -->
        <section v-if="step === 4 && category" class="space-y-6">
            <fieldset class="bg-white p-5 sm:p-6">
                <legend class="sr-only">{{ $t('Use of AI') }}</legend>
                <h2 class="font-semibold">{{ $t('Use of AI') }}</h2>
                <p v-if="category.aiOptions.length === 1" class="mt-1 text-sm text-muted">{{ $t('This category does not accept AI-assisted or generated images.') }}</p>
                <div class="mt-4 space-y-2">
                    <label v-for="option in category.aiOptions" :key="option.value" class="flex items-start gap-3 text-sm">
                        <input v-model="form.ai_declaration" type="radio" name="ai_declaration" :value="option.value" class="mt-1 accent-[var(--color-ink)]" />
                        <span>{{ option.label }}</span>
                    </label>
                </div>
                <InputError :message="form.errors.ai_declaration" />
            </fieldset>

            <div class="bg-white p-5 sm:p-6">
                <label class="flex items-start gap-3 text-sm">
                    <input v-model="form.editing_declaration_accepted" type="checkbox" class="mt-1 accent-[var(--color-ink)]" />
                    <span>
                        {{ $t('I took these photographs, I own all rights to them, and they follow the editing rules of this category.') }}
                        <Link :href="route('categories.show', category.slug)" class="underline" target="_blank">{{ $t('Read the rules') }}</Link>
                    </span>
                </label>
                <InputError :message="form.errors.editing_declaration_accepted" />
            </div>

            <div class="border-t border-line pt-6">
                <p v-if="!imageCountOk" class="mb-3 text-sm text-muted">
                    {{ $t('You can save this as a draft now; it needs :min–:max images before it can go in the cart.', { min: category.minImages, max: category.maxImages }) }}
                </p>
                <p v-if="noAllowance" class="mb-3 text-sm text-accent">{{ $t('You have reached the entry limit for this category. You can still save a draft.') }}</p>
                <div class="flex flex-wrap justify-between gap-3">
                    <button type="button" class="btn border border-line bg-white hover:border-ink" @click="step = 3">&larr; {{ $t('Details') }}</button>
                    <div class="flex flex-wrap gap-3">
                        <button type="button" class="btn border border-ink bg-white hover:bg-ink hover:text-white" :disabled="form.processing" @click="submit(false)">
                            {{ imagesLocked || entry?.status === 'in_cart' ? $t('Save changes') : $t('Save draft') }}
                        </button>
                        <button
                            v-if="!imagesLocked && entry?.status !== 'in_cart'"
                            type="button"
                            class="btn bg-ink text-white hover:bg-accent disabled:opacity-40"
                            :disabled="form.processing || blockers.length > 0 || noAllowance || !imageCountOk || !form.editing_declaration_accepted"
                            @click="submit(true)"
                        >
                            {{ $t('Add to cart') }}
                        </button>
                    </div>
                </div>
            </div>
        </section>
    </UserLayout>
</template>
