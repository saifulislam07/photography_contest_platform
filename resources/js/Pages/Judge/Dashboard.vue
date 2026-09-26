<script setup>
import { Link } from '@inertiajs/vue3';
import JudgeLayout from '@/Layouts/JudgeLayout.vue';
</script>

<template>
    <JudgeLayout>
        <template #header>
            <div class="flex items-center justify-between px-4 py-3 text-sm">
                <span class="font-medium">{{ $t('Judging') }}</span>
                <Link :href="route('logout')" method="post" as="button" class="text-neutral-400 hover:text-white">{{ $t('Log out') }}</Link>
            </div>
        </template>

        <!-- Phase 16 replaces this with the judge's rounds. -->
        <div class="mx-auto max-w-3xl px-4 py-16 text-center">
            <h1 class="text-2xl font-semibold text-white">{{ $t('Welcome, :name', { name: $page.props.auth.user.name }) }}</h1>
            <p class="mt-3 text-neutral-400">{{ $t('No judging rounds are assigned to you yet.') }}</p>
        </div>
    </JudgeLayout>
</template>
