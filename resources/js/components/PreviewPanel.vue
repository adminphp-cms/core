<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { api, ApiError } from '../api'
import { t } from '../i18n'
import type { FormValues } from '../types'
import PreviewFrame from './PreviewFrame.vue'
import UiIcon from './ui/UiIcon.vue'
import UiIconButton from './ui/UiIconButton.vue'

/**
 * The site's page of the item being edited, unsaved changes included, beside the form or over
 * the whole screen. It follows the form while it is open and can be shown at phone or tablet width.
 */
const props = defineProps<{
    module: string
    id?: string
    values: FormValues
    locale: string
    /** Whether there is room beside the form; without it the preview takes the screen. */
    canBeBeside: boolean
}>()

const emit = defineEmits<{ close: [] }>()

const isFullScreen = defineModel<boolean>('fullScreen', { required: true })

type Device = 'desktop' | 'tablet' | 'mobile'

const devices: { value: Device; label: string; icon: string; width: number }[] = [
    { value: 'desktop', label: t('preview.devices.desktop'), icon: 'monitor', width: 1280 },
    { value: 'tablet', label: t('preview.devices.tablet'), icon: 'tablet', width: 768 },
    { value: 'mobile', label: t('preview.devices.mobile'), icon: 'smartphone', width: 390 },
]

const device = ref<Device>('desktop')
const html = ref('')
const error = ref<string | null>(null)
const isLoading = ref(false)
const frameWidth = computed(() => devices.find((option) => option.value === device.value)!.width)

let requestNumber = 0

async function refresh(): Promise<void> {
    const currentRequest = ++requestNumber
    isLoading.value = true

    try {
        const rendered = await api.previewItem(props.module, props.id, props.values, props.locale)

        if (currentRequest === requestNumber) {
            html.value = rendered
            error.value = null
        }
    } catch (exception) {
        if (currentRequest === requestNumber) {
            error.value = exception instanceof ApiError ? exception.message : t('preview.failed')
        }
    } finally {
        if (currentRequest === requestNumber) {
            isLoading.value = false
        }
    }
}

let refreshTimer: ReturnType<typeof setTimeout> | undefined

watch(
    () => [props.values, props.locale],
    () => {
        clearTimeout(refreshTimer)
        refreshTimer = setTimeout(refresh, 600)
    },
    { deep: true },
)

function closeOnEscape(event: KeyboardEvent): void {
    // Beside the form, Escape belongs to the block being edited.
    if (event.key === 'Escape' && isFullScreen.value) {
        emit('close')
    }
}

onMounted(() => {
    refresh()
    document.addEventListener('keydown', closeOnEscape)
})

onBeforeUnmount(() => {
    clearTimeout(refreshTimer)
    document.removeEventListener('keydown', closeOnEscape)
})

const deviceButtonClass = 'grid size-7 place-items-center rounded-md transition-[background,color]'
</script>

<template>
    <div
        class="flex flex-col"
        :class="isFullScreen ? 'fixed inset-0 z-50 bg-canvas' : 'sticky top-(--header-height) h-[calc(100vh-var(--header-height))] border-l border-line bg-pressed'"
        :role="isFullScreen ? 'dialog' : 'region'"
        :aria-modal="isFullScreen || undefined"
        :aria-label="t('preview.title')"
    >
        <header class="flex h-12 flex-none items-center gap-3 border-b border-line bg-surface px-4">
            <UiIcon name="eye" :size="16" class="text-icon" />
            <p class="font-semibold text-strong">{{ t('preview.title') }}</p>
            <p v-if="isFullScreen" class="text-sm text-faint max-md:hidden">{{ t('preview.includes_unsaved', { locale: locale.toUpperCase() }) }}</p>
            <span v-if="isLoading" class="text-sm text-faint max-md:hidden">{{ t('preview.updating') }}</span>

            <div class="ml-auto flex gap-0.5 rounded-md bg-accent-soft p-[3px]" role="group" :aria-label="t('preview.screen_size')">
                <button
                    v-for="option in devices"
                    :key="option.value"
                    type="button"
                    :class="[deviceButtonClass, device === option.value ? 'bg-surface text-ink [box-shadow:inset_0_0_0_1px_var(--ring-control)]' : 'text-muted hover:text-ink']"
                    :aria-pressed="device === option.value"
                    :title="option.label"
                    :aria-label="option.label"
                    @click="device = option.value"
                >
                    <UiIcon :name="option.icon" :size="15" />
                </button>
            </div>
            <UiIconButton :label="t('preview.refresh')" @click="refresh"><UiIcon name="refresh" :size="14" /></UiIconButton>
            <UiIconButton v-if="canBeBeside" :label="isFullScreen ? t('preview.beside') : t('preview.full_screen')" @click="isFullScreen = !isFullScreen">
                <UiIcon :name="isFullScreen ? 'columns' : 'maximize-2'" :size="14" />
            </UiIconButton>
            <UiIconButton :label="t('preview.close')" @click="emit('close')"><UiIcon name="x" :size="14" /></UiIconButton>
        </header>

        <!-- The last page that could be shown stays under the error. -->
        <p v-if="error" class="m-3 rounded-lg border border-danger bg-danger-soft px-4 py-3 text-sm text-danger" role="status">{{ error }}</p>
        <PreviewFrame :html="html" :width="frameWidth" />
    </div>
</template>
