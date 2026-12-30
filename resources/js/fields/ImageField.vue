<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import MediaPicker from '../components/media/MediaPicker.vue'
import UploadDropzone from '../components/media/UploadDropzone.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import { formatBytes } from '../format'
import { t } from '../i18n'
import { useMediasStore } from '../stores/medias'
import type { Media, ImageFieldSchema } from '../types'

const props = defineProps<{
    field: ImageFieldSchema
    modelValue: unknown
    /** Inside a block: the image shown large, as on the page, its actions over it. */
    bare?: boolean
    /** On the page itself: from one edge of the sheet to the other, and a quiet button while empty. */
    isCover?: boolean
}>()

const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>()

const mediasStore = useMediasStore()
const isPickerOpen = ref(false)
const isMissing = ref(false)

const mediaId = computed(() => (typeof props.modelValue === 'string' && props.modelValue !== '' ? props.modelValue : null))
const media = computed<Media | null>(() => (mediaId.value ? (mediasStore.byId[mediaId.value] ?? null) : null))

watch(
    mediaId,
    async (id) => {
        isMissing.value = false

        if (id && !mediasStore.byId[id]) {
            isMissing.value = (await mediasStore.find(id)) === null
        }
    },
    { immediate: true },
)

function choose(chosen: Media): void {
    emit('update:modelValue', chosen.id)
    isPickerOpen.value = false
}
</script>

<template>
    <div v-if="bare" class="flex flex-col gap-2.5">
        <figure v-if="media" class="group/image relative m-0" :class="{ 'my-3 -mx-(--sheet-margin)': isCover }">
            <img
                class="block w-full bg-accent-soft"
                :class="isCover ? 'aspect-[2/1] object-cover' : 'max-h-[480px] rounded-md object-contain'"
                :style="isCover && media.focalPoint ? { objectPosition: `${media.focalPoint.x}% ${media.focalPoint.y}%` } : undefined"
                :src="media.url"
                :alt="media.name"
            />
            <div
                class="absolute top-2.5 right-2.5 flex gap-1.5 opacity-0 transition-opacity group-hover/image:opacity-100 group-focus-within/image:opacity-100 max-md:opacity-100"
            >
                <UiButton @click="isPickerOpen = true"><UiIcon name="image" :size="14" /> {{ t('common.actions.replace') }}</UiButton>
                <UiButton variant="danger" @click="emit('update:modelValue', null)"><UiIcon name="x" :size="14" /> {{ t('common.actions.remove') }}</UiButton>
            </div>
        </figure>

        <p v-else-if="mediaId && isMissing" class="field-error">{{ t('media.field.image_missing') }}</p>

        <UploadDropzone v-if="!media && isCover" inline :label="field.label" @uploaded="choose" @browse="isPickerOpen = true" />
        <div v-else-if="!media" class="flex flex-col gap-2.5 rounded-md bg-sunken p-3">
            <UploadDropzone @uploaded="choose" />
            <UiButton class="self-center" @click="isPickerOpen = true"><UiIcon name="image" :size="14" /> {{ t('media.field.choose_from_library') }}</UiButton>
        </div>

        <MediaPicker v-if="isPickerOpen" :selected-id="mediaId" @pick="choose" @close="isPickerOpen = false" />
    </div>

    <div v-else class="flex flex-col gap-2.5">
        <!-- Stacked where there is little room, as in the side column: the image takes the width. -->
        <div v-if="media" class="@container">
            <div class="flex items-center gap-4 rounded-md border border-ring-control bg-surface p-2.5 @max-sm:flex-col @max-sm:items-stretch @max-sm:gap-2.5">
                <img
                    class="h-28 w-[168px] flex-none rounded-sm bg-accent-soft object-cover @max-sm:aspect-[3/2] @max-sm:h-auto @max-sm:w-full"
                    :src="media.thumbnailUrl ?? media.url"
                    :alt="media.name"
                />
                <div class="flex min-w-0 flex-col gap-0.5">
                    <p class="overflow-hidden font-medium text-ellipsis whitespace-nowrap text-strong">{{ media.name }}</p>
                    <p class="text-xs text-faint">
                        <template v-if="media.width && media.height">{{ media.width }} × {{ media.height }} px · </template>{{ formatBytes(media.size) }}
                    </p>
                    <div class="mt-2.5 flex flex-wrap gap-2">
                        <UiButton @click="isPickerOpen = true"><UiIcon name="image" :size="14" /> {{ t('common.actions.replace') }}</UiButton>
                        <UiButton variant="danger" @click="emit('update:modelValue', null)"><UiIcon name="x" :size="14" /> {{ t('common.actions.remove') }}</UiButton>
                    </div>
                </div>
            </div>
        </div>

        <p v-else-if="mediaId && isMissing" class="field-error">{{ t('media.field.image_missing') }}</p>

        <div v-if="!media" class="flex flex-col items-start gap-2.5 [&_.dropzone]:self-stretch">
            <UploadDropzone compact @uploaded="choose" />
            <UiButton @click="isPickerOpen = true"><UiIcon name="image" :size="14" /> {{ t('media.field.choose_from_library') }}</UiButton>
        </div>

        <MediaPicker v-if="isPickerOpen" :selected-id="mediaId" @pick="choose" @close="isPickerOpen = false" />
    </div>
</template>
