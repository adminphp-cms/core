<script setup lang="ts">
import type { Media } from '../../types'
import UiIcon from '../ui/UiIcon.vue'

/**
 * Thumbnail of a media: the image itself, or a tile with the type of a document ("PDF").
 */
defineProps<{ media: Media }>()
</script>

<template>
    <img
        v-if="media.thumbnailUrl"
        :src="media.thumbnailUrl"
        :alt="media.name"
        :style="media.focalPoint ? { objectPosition: `${media.focalPoint.x}% ${media.focalPoint.y}%` } : undefined"
        loading="lazy"
    />
    <span v-else class="flex flex-col items-center justify-center gap-1.5 bg-accent-soft text-muted" aria-hidden="true">
        <UiIcon name="file-text" :size="22" />
        <span class="text-2xs font-semibold tracking-[0.06em] uppercase">{{ media.extension }}</span>
    </span>
</template>
