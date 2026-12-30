<script setup lang="ts">
/** Title of a page, said once: these pages have no bar above it. */
defineProps<{ title: string; description?: string }>()
</script>

<template>
    <div class="mb-3 flex items-end gap-x-6 gap-y-4 max-md:mb-1 max-md:flex-wrap">
        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
            <h1 class="text-4xl leading-[1.1] font-bold tracking-[-0.035em] text-balance text-strong max-md:text-3xl">{{ title }}</h1>
            <p v-if="description" class="max-w-[60ch] text-md text-muted">{{ description }}</p>
        </div>
        <div v-if="$slots.actions" class="flex gap-2"><slot name="actions" /></div>
    </div>
</template>
