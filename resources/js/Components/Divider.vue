<template>
    <div class="my-6 flex items-center gap-3 text-xs tracking-wide text-muted uppercase">
        <span class="h-px flex-1 bg-line" />
        <slot>{{ $t('or') }}</slot>
        <span class="h-px flex-1 bg-line" />
    </div>
</template>
