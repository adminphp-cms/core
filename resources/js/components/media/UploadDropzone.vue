<script setup lang="ts">
import { computed, ref } from 'vue'
import { api, ApiError } from '../../api'
import { t } from '../../i18n'
import { useMediasStore } from '../../stores/medias'
import type { Media } from '../../types'
import UiIcon from '../ui/UiIcon.vue'

/**
 * `inline` is a single quiet line named by `label`, for the page being written: it opens the library, and takes a dropped image.
 */
/** `image` takes images only (Image field), `any` documents too (library, Files field). */
const props = withDefaults(defineProps<{ multiple?: boolean; compact?: boolean; inline?: boolean; label?: string; kind?: 'image' | 'any' }>(), { multiple: false, compact: false, inline: false, label: '', kind: 'image' })

const dropText = computed(() => {
    if (props.kind === 'image') {
        return props.multiple ? t('media.upload.drop_images') : t('media.upload.drop_image')
    }

    return props.multiple ? t('media.upload.drop_files') : t('media.upload.drop_file')
})

const emit = defineEmits<{ uploaded: [media: Media]; browse: [] }>()

const mediasStore = useMediasStore()
const input = ref<HTMLInputElement | null>(null)
const isDragging = ref(false)
const uploadingCount = ref(0)
const errors = ref<string[]>([])

/**
 * Uploads one file after the other, so a batch keeps the order it was dropped in.
 */
async function upload(files: FileList | File[]): Promise<void> {
    errors.value = []

    for (const file of Array.from(files)) {
        uploadingCount.value++

        try {
            const media = await api.uploadMedia(file)
            mediasStore.remember(media)
            emit('uploaded', media)
        } catch (error) {
            const message = error instanceof ApiError ? (error.errors.file?.[0] ?? error.message) : t('media.upload.failed')
            errors.value.push(t('media.upload.file_error', { file: file.name, message }))
        } finally {
            uploadingCount.value--
        }
    }
}

function onDrop(event: DragEvent): void {
    isDragging.value = false

    if (event.dataTransfer?.files.length) {
        upload(event.dataTransfer.files)
    }
}

function onPick(event: Event): void {
    const target = event.target as HTMLInputElement

    if (target.files?.length) {
        upload(target.files)
    }

    target.value = ''
}

/**
 * The compact variant sits in a row inside the media picker, the regular one is a centred block.
 */
const layoutClasses = computed(() => (props.compact ? 'flex-row justify-start gap-3 rounded-lg px-4 py-3.5 text-left' : 'flex-col gap-1.5 rounded-lg px-5 py-7 text-center'))

const stateClasses = computed(() => (isDragging.value ? 'border-brand bg-brand-soft' : 'border-ring-control bg-surface hover:border-icon'))

defineExpose({ open: () => input.value?.click() })
</script>

<template>
    <div v-if="inline" @dragover.prevent="isDragging = true" @dragleave.prevent="isDragging = false" @drop.prevent="onDrop">
        <button
            type="button"
            class="-mx-2.5 flex min-h-10 items-center gap-2.5 rounded-md px-2.5 text-md text-muted transition-[background,color] hover:bg-hover hover:text-ink"
            :class="{ 'bg-brand-soft text-brand': isDragging }"
            :title="dropText"
            @click="emit('browse')"
        >
            <UiIcon :name="uploadingCount > 0 ? 'upload' : 'image-plus'" :size="18" />
            {{ uploadingCount > 0 ? t('media.upload.uploading') : label }}
        </button>
        <p v-for="error in errors" :key="error" class="field-error" role="alert">{{ error }}</p>
    </div>

    <div
        v-else
        class="dropzone flex items-center border-[1.5px] border-dashed transition-[background,border-color]"
        :class="[layoutClasses, stateClasses]"
        @dragover.prevent="isDragging = true"
        @dragleave.prevent="isDragging = false"
        @drop.prevent="onDrop"
    >
        <input ref="input" type="file" :accept="kind === 'image' ? 'image/*' : undefined" :multiple="multiple" hidden @change="onPick" />

        <span class="icon-tile" :class="uploadingCount > 0 ? 'text-brand' : 'text-muted'" aria-hidden="true"><UiIcon :name="uploadingCount > 0 ? 'upload' : kind === 'image' ? 'image-plus' : 'upload'" :size="18" /></span>

        <p class="text-muted">
            <template v-if="uploadingCount > 0">{{ t('media.upload.uploading') }}</template>
            <template v-else>
                {{ dropText }}
                <button type="button" class="link-button text-[length:inherit] text-brand" @click="input?.click()">{{ t('media.upload.browse') }}</button>
            </template>
        </p>
        <p v-if="!compact" class="text-xs text-faint">{{ kind === 'image' ? t('media.upload.image_formats') : t('media.upload.file_formats') }}</p>

        <ul v-if="errors.length" class="mx-0 mt-1 mb-0 list-none p-0 text-sm text-danger" role="alert">
            <li v-for="error in errors" :key="error">{{ error }}</li>
        </ul>
    </div>
</template>
