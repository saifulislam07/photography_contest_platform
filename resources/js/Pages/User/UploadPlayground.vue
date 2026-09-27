<script setup>
import { computed, ref } from 'vue';
import PhotoUploader from '@/Components/PhotoUploader.vue';
import UserLayout from '@/Layouts/UserLayout.vue';

// LOCAL ONLY — manual test bench for <PhotoUploader>. Removed in Phase 9.
const props = defineProps({
    categories: { type: Array, required: true },
    acceptsSubmissions: { type: Boolean, required: true },
});

const categoryId = ref(props.categories[0]?.id ?? null);
const category = computed(() => props.categories.find((c) => c.id === categoryId.value));
const uploadIds = ref([]);
</script>

<template>
    <UserLayout title="Upload test (local only)">
        <div class="max-w-2xl space-y-6">
            <p v-if="!acceptsSubmissions" class="rounded-md bg-amber-50 p-4 text-sm text-amber-900">The active edition is not in an entry phase — the API will refuse uploads.</p>
            <p v-if="!categories.length" class="text-muted">No active categories in the current edition.</p>

            <template v-else>
                <label class="block text-sm">
                    <span class="mb-1 block font-medium">Category</span>
                    <select v-model="categoryId" class="w-full rounded-md border border-line bg-white px-3 py-2">
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }} ({{ c.rules.type }}, {{ c.rules.minImages }}–{{ c.rules.maxImages }} images)</option>
                    </select>
                </label>

                <PhotoUploader v-if="category" :key="category.id" v-model="uploadIds" :category-id="category.id" :rules="category.rules" />

                <pre class="rounded-md bg-gray-100 p-3 text-xs">Upload ids: {{ uploadIds }}</pre>
            </template>
        </div>
    </UserLayout>
</template>
