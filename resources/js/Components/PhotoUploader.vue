<script setup>
import AwsS3 from '@uppy/aws-s3';
import Uppy from '@uppy/core';
import GoldenRetriever from '@uppy/golden-retriever';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { trans } from '@/i18n';
import { api, readDimensions } from '@/utils/uploadApi';

/**
 * Direct-to-storage photo uploader (Uppy + AWS S3 multipart).
 *
 * File bytes go from the browser straight to the bucket with presigned part URLs;
 * our API only starts, signs, completes and aborts. Uploads survive a page reload
 * (Golden Retriever) and resume from the parts already stored.
 *
 * v-model: list of Upload ids that finished uploading.
 *
 * Verification mode (`verification` prop, Phase 17): files proving a shortlisted
 * entry — RAW, originals, PDFs — checked by extension and size, sent to the
 * verification endpoints (open after entries close).
 */
const props = defineProps({
    categoryId: { type: Number, default: null },
    // App\Data\CategoryUploadRules::toArray() (contest images)
    rules: { type: Object, default: null },
    // { requestId, extensions: ['nef', …], maxFileBytes, maxFiles } (verification files)
    verification: { type: Object, default: null },
    maxFiles: { type: Number, default: null },
    modelValue: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue', 'uploaded', 'processed', 'error']);

const MB = 1024 * 1024;
const files = reactive({}); // uppy file id → view state
const errors = ref([]);
const dragging = ref(false);
const input = ref(null);
let uppy = null;

const list = computed(() => Object.values(files));
const isVerification = !!props.verification;
const maxBytes = isVerification ? props.verification.maxFileBytes : props.rules.maxFileBytes;
const extensions = isVerification ? props.verification.extensions.map((e) => `.${e}`) : null;
const endpoints = isVerification
    ? { store: route('uploads.verification.store'), sign: 'uploads.verification.parts.sign', list: 'uploads.verification.parts.index', complete: 'uploads.verification.complete' }
    : { store: route('uploads.store'), sign: 'uploads.parts.sign', list: 'uploads.parts.index', complete: 'uploads.complete' };

const limit = computed(() => props.maxFiles ?? (isVerification ? props.verification.maxFiles : props.rules.maxImages) ?? 1);
// Failed and rejected files don't use up a slot.
const canAddMore = computed(() => list.value.filter((f) => !['error', 'rejected'].includes(f.state)).length < limit.value);
const accept = computed(() => (isVerification ? extensions : props.rules.allowedMimes).join(','));

function track(file, patch) {
    files[file.id] = { ...(files[file.id] ?? { id: file.id, name: file.name, size: file.size, progress: 0, state: 'queued', paused: false }), ...patch };
}

function fail(message) {
    errors.value = [...errors.value, message];
    emit('error', message);
}

function emitIds() {
    // Only processed, accepted images can be used in an entry.
    emit('update:modelValue', list.value.filter((f) => f.state === 'ready' && f.upload).map((f) => f.upload.id));
}

/** Browser-side checks before anything is sent (the server re-checks everything). */
async function precheck(file) {
    if (isVerification) {
        const ext = `.${(file.name.split('.').pop() || '').toLowerCase()}`;
        if (!extensions.includes(ext)) return trans('This file type is not accepted.');
        if (file.size > maxBytes) return trans('The file is larger than the :mb MB limit.', { mb: Math.round(maxBytes / MB) });
        return null;
    }

    const { rules } = props;

    if (!rules.allowedMimes.includes(file.type)) {
        return trans('This file type is not accepted.');
    }
    if (file.size > rules.maxFileBytes) {
        return trans('The file is larger than the :mb MB limit.', { mb: Math.round(rules.maxFileBytes / MB) });
    }

    const dims = await readDimensions(file.data);
    if (dims) {
        const longEdge = Math.max(dims.width, dims.height);
        if (longEdge < rules.minLongEdgePx) {
            return trans('The long edge is :px px; it must be at least :min px.', { px: longEdge, min: rules.minLongEdgePx });
        }
        if (rules.maxLongEdgePx && longEdge > rules.maxLongEdgePx) {
            return trans('The long edge is :px px; it must be at most :max px.', { px: longEdge, max: rules.maxLongEdgePx });
        }
        track(file, { width: dims.width, height: dims.height });
    }

    return null;
}

onMounted(() => {
    uppy = new Uppy({
        id: isVerification ? `verification-uploader-${props.verification.requestId}` : `photo-uploader-${props.categoryId}`,
        autoProceed: false,
        restrictions: { allowedFileTypes: isVerification ? extensions : props.rules.allowedMimes, maxFileSize: maxBytes },
    });

    uppy.use(AwsS3, {
        shouldUseMultipart: true,
        limit: 3,
        // S3 parts must be ≥ 5 MB; stay well under the 10 000-part limit.
        getChunkSize: (file) => Math.max(8 * MB, Math.ceil(file.size / 9000)),
        async createMultipartUpload(file) {
            const data = await api('POST', endpoints.store, isVerification
                ? { verification_request_id: props.verification.requestId, filename: file.name, type: file.type, size: file.size }
                : { category_id: props.categoryId, filename: file.name, type: file.type, size: file.size });
            uppy.setFileMeta(file.id, { uploadRecordId: data.upload.id });
            return { uploadId: data.uploadId, key: data.key };
        },
        async signPart(file, { partNumber, signal }) {
            const data = await api('POST', route(endpoints.sign, file.meta.uploadRecordId), { partNumber }, signal);
            return { method: 'PUT', url: data.url };
        },
        async listParts(file, { signal }) {
            const data = await api('GET', route(endpoints.list, file.meta.uploadRecordId), undefined, signal);
            return data.parts;
        },
        async completeMultipartUpload(file, { parts, signal }) {
            const data = await api('POST', route(endpoints.complete, file.meta.uploadRecordId), { parts }, signal);
            return { upload: data.upload };
        },
        async abortMultipartUpload(file) {
            if (file.meta.uploadRecordId) {
                await api('DELETE', route('uploads.destroy', file.meta.uploadRecordId)).catch(() => {});
            }
        },
    });

    // Resume after a reload or crash: file blobs are kept in IndexedDB for a day. Golden
    // Retriever only keeps files up to 10 MB by default — far below a photo contest's
    // originals — so size its store from the category limit (passed through to IndexedDBStore).
    uppy.use(GoldenRetriever, {
        serviceWorker: false,
        expires: 24 * 60 * 60 * 1000,
        indexedDB: {
            maxFileSize: maxBytes,
            maxTotalSize: Math.min(maxBytes * limit.value, 2 * 1024 * MB),
        },
    });

    uppy.on('file-added', async (file) => {
        if (!canAddMore.value) {
            uppy.removeFile(file.id);
            fail(trans('You can add up to :count images here.', { count: limit.value }));
            return;
        }
        track(file, { state: 'checking' });
        const problem = await precheck(file);
        if (problem) {
            uppy.removeFile(file.id);
            delete files[file.id];
            fail(`${file.name}: ${problem}`);
            return;
        }
        track(file, { state: 'uploading' });
        uppy.upload();
    });
    // After a reload Golden Retriever restores the files; confirming makes Uppy continue
    // each multipart upload from the parts already stored (via listParts), not from zero.
    uppy.on('restored', () => {
        uppy.getFiles().forEach((file) => {
            if (file.progress?.uploadComplete) {
                return;
            }
            track(file, file.isGhost
                ? { state: 'error', error: trans('Please add this file again to continue uploading it.') }
                : { state: 'uploading', progress: file.progress?.percentage ?? 0 });
        });
        uppy.emit('restore-confirmed');
    });
    uppy.on('upload-progress', (file, progress) => {
        if (file && progress.bytesTotal) track(file, { progress: Math.round((progress.bytesUploaded / progress.bytesTotal) * 100) });
    });
    uppy.on('upload-success', (file, response) => {
        const upload = response?.body?.upload;
        track(file, { state: 'processing', progress: 100, upload });
        emit('uploaded', upload);
        if (upload) pollUntilProcessed(file, upload.id);
    });
    uppy.on('upload-error', (file, error) => {
        const rejected = error?.data?.upload?.status === 'rejected';
        track(file, { state: 'error', error: rejected ? error.data.upload.rejectionReason : error?.message ?? trans('Upload failed.') });
    });
    uppy.on('restriction-failed', (file, error) => fail(error.message));
});

// After the bytes are stored the server processes the image (queue). Poll its status
// until it is ready (show the thumbnail) or rejected (show why). Simple polling is enough.
const POLL_MS = 2000;
const POLL_MAX = 300; // ~10 minutes
const timers = new Set();

function pollUntilProcessed(file, uploadId, attempt = 0) {
    const timer = setTimeout(async () => {
        timers.delete(timer);
        try {
            const { upload } = await api('GET', route('uploads.show', uploadId));
            if (upload.status === 'ready') {
                track(file, { state: 'ready', upload, thumbUrl: upload.thumbUrl, width: upload.width, height: upload.height });
                emit('processed', upload);
                emitIds();
                return;
            }
            if (upload.status === 'rejected' || upload.status === 'failed') {
                track(file, { state: 'rejected', upload, error: upload.rejectionReason });
                emitIds();
                return;
            }
        } catch {
            // transient network error: keep polling
        }
        if (attempt < POLL_MAX) {
            pollUntilProcessed(file, uploadId, attempt + 1);
        } else {
            track(file, { state: 'error', error: trans('Processing is taking longer than usual. Check back later.') });
        }
    }, POLL_MS);
    timers.add(timer);
}

onBeforeUnmount(() => {
    timers.forEach(clearTimeout);
    uppy?.destroy();
});

function addFiles(fileList) {
    errors.value = [];
    for (const file of fileList) {
        try {
            uppy.addFile({ name: file.name, type: file.type, data: file, source: 'Local' });
        } catch {
            // restriction-failed already reported it
        }
    }
}

function onPick(event) {
    addFiles(event.target.files);
    event.target.value = '';
}

function onDrop(event) {
    dragging.value = false;
    addFiles(event.dataTransfer.files);
}

function togglePause(file) {
    const paused = uppy.pauseResume(file.id);
    track(file, { paused: !!paused });
}

function retry(file) {
    track(file, { state: 'uploading', error: null });
    uppy.retryUpload(file.id);
}

function remove(file) {
    uppy.removeFile(file.id);
    delete files[file.id];
    emitIds();
}

const sizeLabel = (bytes) => (bytes >= MB ? `${(bytes / MB).toFixed(1)} MB` : `${Math.round(bytes / 1024)} KB`);
</script>

<template>
    <div class="space-y-4">
        <div
            v-if="canAddMore"
            class="rounded-xl border-2 border-dashed p-8 text-center transition"
            :class="dragging ? 'border-accent bg-accent/5' : 'border-line bg-white'"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <p class="font-medium">{{ isVerification ? $t('Drag your files here') : $t('Drag your photos here') }}</p>
            <p class="mt-1 text-sm text-muted">
                {{ $t('or') }}
                <button type="button" class="font-medium text-accent underline" @click="input.click()">{{ $t('choose files') }}</button>
            </p>
            <p v-if="isVerification" class="mt-3 text-xs text-muted">
                {{ $t('RAW, JPEG, TIFF, PNG, HEIC or PDF') }} · {{ $t('up to :mb MB', { mb: Math.round(maxBytes / MB) }) }}
            </p>
            <p v-else class="mt-3 text-xs text-muted">
                {{ rules.allowedMimes.map((m) => m.split('/')[1].toUpperCase()).join(', ') }} ·
                {{ $t('long edge at least :px px', { px: rules.minLongEdgePx }) }} ·
                {{ $t('up to :mb MB', { mb: Math.round(rules.maxFileBytes / MB) }) }}
            </p>
            <input ref="input" type="file" class="sr-only" :accept="accept" :multiple="limit > 1" @change="onPick" />
        </div>

        <ul v-if="errors.length" class="space-y-1 text-sm text-accent" role="alert">
            <li v-for="(message, index) in errors" :key="index">{{ message }}</li>
        </ul>

        <ul v-if="list.length" class="divide-y divide-line rounded-xl border border-line bg-white">
            <li v-for="file in list" :key="file.id" class="p-4">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <img v-if="file.thumbUrl" :src="file.thumbUrl" alt="" class="h-14 w-14 shrink-0 rounded object-cover" />
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium" :title="file.name">{{ file.name }}</p>
                            <p class="text-xs text-muted">
                                {{ sizeLabel(file.size) }}
                                <template v-if="file.width"> · {{ file.width }} × {{ file.height }} px</template>
                            </p>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-3 text-xs">
                        <span v-if="file.state === 'processing'" class="font-medium text-muted" role="status">{{ $t('Uploaded — processing…') }}</span>
                        <span v-if="file.state === 'ready'" class="font-medium text-green-700" role="status">{{ $t('Ready') }}</span>
                        <span v-if="file.state === 'rejected'" class="font-medium text-accent" role="status">{{ $t('Not accepted') }}</span>
                        <button v-if="file.state === 'uploading'" type="button" class="underline" @click="togglePause(file)">
                            {{ file.paused ? $t('Resume') : $t('Pause') }}
                        </button>
                        <button v-if="file.state === 'error'" type="button" class="font-medium text-accent underline" @click="retry(file)">{{ $t('Retry') }}</button>
                        <button type="button" class="text-muted underline" :aria-label="$t('Remove :name', { name: file.name })" @click="remove(file)">
                            {{ $t('Remove') }}
                        </button>
                    </div>
                </div>
                <div
                    v-if="['checking', 'uploading', 'processing'].includes(file.state)"
                    class="mt-3 h-1.5 overflow-hidden rounded-full bg-gray-100"
                    role="progressbar"
                    :aria-valuenow="file.progress"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="file.name"
                >
                    <div
                        class="h-full rounded-full transition-all"
                        :class="file.state === 'processing' ? 'animate-pulse bg-green-600' : 'bg-accent'"
                        :style="{ width: `${file.progress}%` }"
                    />
                </div>
                <p v-if="file.state === 'error' || file.state === 'rejected'" class="mt-2 text-sm text-accent">{{ file.error }}</p>
            </li>
        </ul>
    </div>
</template>
