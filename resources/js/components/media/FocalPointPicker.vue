<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { api } from '../../api'
import { useToast } from '../../composables/useToast'
import { t } from '../../i18n'
import type { FocalPoint, Media } from '../../types'
import UiButton from '../ui/UiButton.vue'
import UiIcon from '../ui/UiIcon.vue'

/**
 * The image of the media library with its focal point: a click (or the arrow keys) picks the
 * point kept in view when the site crops the image, saved at once. Two crops show the effect.
 */
const props = defineProps<{ media: Media }>()

const emit = defineEmits<{ updated: [media: Media] }>()

const toast = useToast()
const point = ref<FocalPoint | null>(props.media.focalPoint)
const isSaving = ref(false)

watch(
    () => props.media,
    (media) => (point.value = media.focalPoint),
)

const shownPoint = computed<FocalPoint>(() => point.value ?? { x: 50, y: 50 })
const objectPosition = computed(() => `${shownPoint.value.x}% ${shownPoint.value.y}%`)

async function save(focalPoint: FocalPoint | null): Promise<void> {
    isSaving.value = true

    try {
        const media = await api.updateMediaFocalPoint(props.media.id, focalPoint)
        emit('updated', { ...props.media, focalPoint: media.focalPoint })
        toast.success(focalPoint ? t('media.focal.saved') : t('media.focal.cleared'))
    } catch (error) {
        point.value = props.media.focalPoint
        toast.error(error instanceof Error ? error.message : t('media.focal.failed'))
    } finally {
        isSaving.value = false
    }
}

function clamp(value: number): number {
    return Math.min(100, Math.max(0, Math.round(value)))
}

function pick(event: MouseEvent): void {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect()

    point.value = { x: clamp(((event.clientX - box.left) / box.width) * 100), y: clamp(((event.clientY - box.top) / box.height) * 100) }
    save(point.value)
}

let keyboardTimer: ReturnType<typeof setTimeout> | undefined

/**
 * Arrow keys move the point by 5% (1% with Shift), saved once the keys are released for a moment.
 */
function move(event: KeyboardEvent): void {
    const step = event.shiftKey ? 1 : 5
    const moves: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }
    const delta = moves[event.key]

    if (!delta) {
        return
    }

    event.preventDefault()
    point.value = { x: clamp(shownPoint.value.x + delta[0]), y: clamp(shownPoint.value.y + delta[1]) }

    clearTimeout(keyboardTimer)
    keyboardTimer = setTimeout(() => point.value && save(point.value), 500)
}

function reset(): void {
    clearTimeout(keyboardTimer)
    point.value = null
    save(null)
}

onBeforeUnmount(() => clearTimeout(keyboardTimer))
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <div class="flex justify-center rounded-md [background:repeating-conic-gradient(var(--accent-soft)_0%_25%,var(--surface)_0%_50%)_50%/16px_16px]">
            <button
                type="button"
                class="relative block cursor-crosshair border-0 bg-transparent p-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :aria-label="t('media.focal.label', { x: shownPoint.x, y: shownPoint.y })"
                :disabled="isSaving"
                @click="pick"
                @keydown="move"
            >
                <img :src="media.thumbnailUrl ?? media.url" :alt="media.name" class="block max-h-60 max-w-full" draggable="false" />
                <span
                    class="pointer-events-none absolute size-5 -translate-1/2 rounded-full border-2 border-white bg-brand/70 shadow-[0_0_0_1px_rgb(0_0_0/0.35)]"
                    :class="{ 'opacity-50': !point }"
                    :style="{ left: `${shownPoint.x}%`, top: `${shownPoint.y}%` }"
                    aria-hidden="true"
                />
            </button>
        </div>

        <p class="m-0 text-xs text-faint">{{ t('media.focal.hint') }}</p>

        <div class="grid grid-cols-[1fr_2fr] gap-2" aria-hidden="true">
            <figure class="m-0 flex flex-col gap-1">
                <img :src="media.thumbnailUrl ?? media.url" alt="" class="aspect-square w-full rounded-sm object-cover" :style="{ objectPosition }" />
                <figcaption class="text-2xs text-faint">{{ t('media.focal.square') }}</figcaption>
            </figure>
            <figure class="m-0 flex flex-col gap-1">
                <img :src="media.thumbnailUrl ?? media.url" alt="" class="aspect-[16/9] w-full rounded-sm object-cover" :style="{ objectPosition }" />
                <figcaption class="text-2xs text-faint">{{ t('media.focal.wide') }}</figcaption>
            </figure>
        </div>

        <UiButton v-if="point" :disabled="isSaving" @click="reset"><UiIcon name="x" :size="14" /> {{ t('media.focal.reset') }}</UiButton>
    </div>
</template>
