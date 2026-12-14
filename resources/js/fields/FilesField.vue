<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import MediaPicker from '../components/media/MediaPicker.vue'
import MediaPreview from '../components/media/MediaPreview.vue'
import UploadDropzone from '../components/media/UploadDropzone.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import { formatBytes } from '../format'
import { t, tc } from '../i18n'
import { useMediasStore } from '../stores/medias'
import type { FilesFieldSchema, Media } from '../types'

/**
 * Files of the media library to download from the site, in the order chosen:
 * uploaded here or picked in the library, moved up and down, removed.
 */
const props = defineProps<{
    field: FilesFieldSchema
    modelValue: unknown
}>()

const emit = defineEmits<{ 'update:modelValue': [value: string[]] }>()

const mediasStore = useMediasStore()
const isPickerOpen = ref(false)
/** Ids whose media no longer exists in the library. */
const missingIds = ref<string[]>([])

const ids = computed(() => (Array.isArray(props.modelValue) ? (props.modelValue as unknown[]).filter((id): id is string => typeof id === 'string') : []))
const canAdd = computed(() => props.field.max === null || ids.value.length < props.field.max)

watch(
    ids,
    async (newIds) => {
        const found = await Promise.all(newIds.map((id) => mediasStore.find(id)))
        missingIds.value = newIds.filter((_, index) => found[index] === null)
    },
    { immediate: true },
)

function update(newIds: string[]): void {
    emit('update:modelValue', newIds)
}

/** Adds a file at the end, unless it is there already or the field is full. */
function add(media: Media): void {
    mediasStore.remember(media)

    if (!ids.value.includes(media.id) && canAdd.value) {
        update([...ids.value, media.id])
    }

    isPickerOpen.value = false
}

function move(index: number, offset: -1 | 1): void {
    const newIds = [...ids.value]
    const [moved] = newIds.splice(index, 1)
    newIds.splice(index + offset, 0, moved)
    update(newIds)
}

function remove(index: number): void {
    update(ids.value.filter((_, idIndex) => idIndex !== index))
}

const iconButtonClass = 'grid size-7 place-items-center rounded-[6px] border-none bg-transparent text-icon hover:not-disabled:bg-nav-hover hover:not-disabled:text-ink disabled:opacity-40'
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <ol v-if="ids.length" class="m-0 flex list-none flex-col divide-y divide-line rounded-lg border border-ring-control bg-surface p-0">
            <li v-for="(id, index) in ids" :key="id" class="flex items-center gap-3 py-2 pr-2 pl-2.5">
                <template v-if="mediasStore.byId[id]">
                    <MediaPreview :media="mediasStore.byId[id]" class="size-10 flex-none overflow-hidden rounded-sm object-cover [&_svg]:size-4" />
                    <div class="flex min-w-0 flex-1 flex-col">
                        <a :href="mediasStore.byId[id].url" target="_blank" rel="noopener" class="truncate font-medium text-ink no-underline hover:underline">{{ mediasStore.byId[id].name }}</a>
                        <span class="text-xs text-faint uppercase tabular-nums">{{ mediasStore.byId[id].extension }} · {{ formatBytes(mediasStore.byId[id].size) }}</span>
                    </div>
                </template>
                <p v-else-if="missingIds.includes(id)" class="field-error m-0 flex-1">{{ t('media.field.file_missing') }}</p>
                <span v-else class="flex-1 text-faint">{{ t('common.loading') }}</span>

                <div class="flex flex-none items-center">
                    <template v-if="ids.length > 1">
                        <button type="button" :class="iconButtonClass" :title="t('fields.actions.move_up')" :aria-label="t('fields.actions.move_up')" :disabled="index === 0" @click="move(index, -1)">
                            <UiIcon name="arrow-up" :size="14" />
                        </button>
                        <button type="button" :class="iconButtonClass" :title="t('fields.actions.move_down')" :aria-label="t('fields.actions.move_down')" :disabled="index === ids.length - 1" @click="move(index, 1)">
                            <UiIcon name="arrow-down" :size="14" />
                        </button>
                    </template>
                    <button type="button" :class="iconButtonClass" :title="t('common.actions.remove')" :aria-label="t('common.actions.remove')" @click="remove(index)">
                        <UiIcon name="x" :size="14" />
                    </button>
                </div>
            </li>
        </ol>

        <div v-if="canAdd" class="flex flex-col items-start gap-2.5 [&_.dropzone]:self-stretch">
            <UploadDropzone compact multiple kind="any" @uploaded="add" />
            <UiButton @click="isPickerOpen = true"><UiIcon name="file-text" :size="14" /> {{ t('media.field.choose_from_library') }}</UiButton>
        </div>
        <p v-if="field.max !== null" class="m-0 text-xs text-faint">{{ tc('media.field.files_count', field.max, { count: ids.length, max: field.max }) }}</p>

        <MediaPicker v-if="isPickerOpen" kind="any" @pick="add" @close="isPickerOpen = false" />
    </div>
</template>
