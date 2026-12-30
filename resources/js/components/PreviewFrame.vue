<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { t } from '../i18n'

/**
 * The previewed page, drawn at the width of a real screen and scaled to the room there is. A new
 * version loads behind the one shown and takes its place, at the same scroll position, once ready.
 */
const props = defineProps<{ html: string; width: number }>()

interface Frame {
    id: number
    html: string
    isReady: boolean
}

const root = ref<HTMLElement | null>(null)
const frames = ref<Frame[]>([])
const room = ref({ width: 0, height: 0 })
let lastId = 0

/** Links of the previewed page open in a new tab instead of inside the panel. */
function withLinksOutside(html: string): string {
    return html.includes('<head>') ? html.replace('<head>', '<head><base target="_blank">') : html
}

watch(
    () => props.html,
    (html) => {
        if (html !== '') {
            frames.value = [...frames.value.filter((frame) => frame.isReady), { id: ++lastId, html: withLinksOutside(html), isReady: false }]
        }
    },
    { immediate: true },
)

function windowOf(id: number): Window | null {
    return root.value?.querySelector<HTMLIFrameElement>(`[data-frame="${id}"]`)?.contentWindow ?? null
}

function onLoad(frame: Frame): void {
    const shown = frames.value.find((candidate) => candidate.isReady && candidate.id !== frame.id)

    if (frame.isReady || !frames.value.some((candidate) => candidate.id === frame.id)) {
        return
    }

    if (shown) {
        windowOf(frame.id)?.scrollTo({ top: windowOf(shown.id)?.scrollY ?? 0, behavior: 'instant' })
    }

    frames.value = [{ ...frame, isReady: true }]
}

const scale = computed(() => (room.value.width === 0 ? 1 : Math.min(1, room.value.width / props.width)))
/** A screen narrower than the room keeps its width; the widest one takes all of it. */
const frameWidth = computed(() => (props.width >= 1280 ? Math.max(props.width, room.value.width) : props.width))

const frameStyle = computed(() => ({
    width: `${frameWidth.value}px`,
    height: `${room.value.height / scale.value}px`,
    left: `${Math.max(0, (room.value.width - frameWidth.value * scale.value) / 2)}px`,
    transform: `scale(${scale.value})`,
}))

const observer = new ResizeObserver(([entry]) => {
    room.value = { width: entry.contentRect.width, height: entry.contentRect.height }
})

onMounted(() => root.value && observer.observe(root.value))
onBeforeUnmount(() => observer.disconnect())
</script>

<template>
    <div ref="root" class="relative min-h-0 w-full flex-1 overflow-hidden">
        <iframe
            v-for="frame in frames"
            :key="frame.id"
            :data-frame="frame.id"
            :srcdoc="frame.html"
            :title="t('preview.frame_title')"
            :aria-hidden="!frame.isReady"
            class="absolute top-0 origin-top-left border-none bg-white"
            :class="{ invisible: !frame.isReady }"
            :style="frameStyle"
            @load="onLoad(frame)"
        />
    </div>
</template>
