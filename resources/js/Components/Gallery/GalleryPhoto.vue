<script setup>
// A responsive gallery image (srcset from App\Services\Gallery\ShowcaseImages). Width and
// height are always set so the layout never jumps while images load.
defineProps({
    photo: { type: Object, required: true },
    sizes: { type: String, default: '(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw' },
    eager: { type: Boolean, default: false },
    imgClass: { type: String, default: 'size-full object-cover' },
});
</script>

<template>
    <img
        :src="photo.src"
        :srcset="photo.srcset"
        :sizes="sizes"
        :width="photo.width"
        :height="photo.height"
        :alt="photo.alt ?? ''"
        :loading="eager ? 'eager' : 'lazy'"
        :fetchpriority="eager ? 'high' : 'auto'"
        decoding="async"
        :class="imgClass"
    />
</template>
