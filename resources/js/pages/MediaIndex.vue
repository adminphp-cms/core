<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { api } from '../api'
import MediaGrid from '../components/media/MediaGrid.vue'
import FocalPointPicker from '../components/media/FocalPointPicker.vue'
import MediaPreview from '../components/media/MediaPreview.vue'
import UploadDropzone from '../components/media/UploadDropzone.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LoadMore from '../components/ui/LoadMore.vue'
import PageIntro from '../components/ui/PageIntro.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import UiIconButton from '../components/ui/UiIconButton.vue'
import { usePagedList } from '../composables/usePagedList'
import { useToast } from '../composables/useToast'
import { formatBytes, formatDateTime } from '../format'
import { t, tc } from '../i18n'
import { useMediasStore } from '../stores/medias'
import { useRoute, type RouteLocationRaw } from 'vue-router'
import type { Media, MediaUsage } from '../types'

const route = useRoute()
const mediasStore = useMediasStore()
const search = ref('')
const selected = ref<Media | null>(null)
const copied = ref(false)
const isDeleting = ref(false)
const toast = useToast()

/**
 * Next to the details card the grid shrinks to a column; on narrow screens the details move above it.
 */
const detailLayoutClasses = 'grid grid-cols-[minmax(0,1fr)_300px] items-start gap-4 max-lg:flex max-lg:flex-col-reverse'

const { items: medias, total, isLoaded, isLoadingMore, hasMore, load, loadMore } = usePagedList<Media>(async (page) => {
    const response = await api.medias(search.value.trim(), undefined, page)
    response.data.forEach(mediasStore.remember)

    return response
})

/**
 * Loads the contents using the selected image; the listing only knows how many there are.
 */
watch(
    () => selected.value?.id,
    async (id) => {
        if (!id) {
            return
        }

        const media = await api.media(id)

        if (selected.value?.id === id) {
            selected.value = media
        }
    },
)

/**
 * A trashed content cannot be opened: its link leads to the trash of its module.
 */
function usageLocation(usage: MediaUsage): RouteLocationRaw {
    if (!usage.id) {
        return { name: 'settings' }
    }

    return usage.isTrashed
        ? { name: 'module.index', params: { module: usage.type }, query: { view: 'trash' } }
        : { name: 'module.edit', params: { module: usage.type, id: usage.id } }
}

async function deleteSelected(): Promise<void> {
    const media = selected.value

    if (!media || !window.confirm(t('media.library.confirm_delete', { name: media.name }))) {
        return
    }

    isDeleting.value = true

    try {
        await api.deleteMedia(media.id)
        mediasStore.forget(media.id)
        medias.value = medias.value.filter((candidate) => candidate.id !== media.id)
        total.value--
        selected.value = null
        toast.success(t(media.mimeType.startsWith('image/') ? 'media.library.deleted_image' : 'media.library.deleted_file'))
    } catch (error) {
        toast.error(error instanceof Error ? error.message : t('media.library.delete_failed'))
    } finally {
        isDeleting.value = false
    }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(search, () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(load, 250)
})

/**
 * Keeps the new focal point everywhere the media shows: the details, the grid and the forms.
 */
function onFocalPointUpdated(media: Media): void {
    mediasStore.remember(media)
    medias.value = medias.value.map((candidate) => (candidate.id === media.id ? { ...candidate, focalPoint: media.focalPoint } : candidate))

    if (selected.value?.id === media.id) {
        selected.value = { ...selected.value, focalPoint: media.focalPoint }
    }
}

function onUploaded(media: Media): void {
    medias.value = [media, ...medias.value]
    total.value++
    selected.value = media
}

async function copyUrl(): Promise<void> {
    if (selected.value) {
        await navigator.clipboard.writeText(new URL(selected.value.url, window.location.origin).href)
        copied.value = true
        setTimeout(() => (copied.value = false), 1500)
    }
}

/** A link to one file (`?file=`, from the dashboard) opens its details. */
onMounted(async () => {
    await load()
    selected.value = medias.value.find((media) => media.id === route.query.file) ?? null
})
</script>

<template>
    <main class="page">
        <div class="page-body">
            <PageIntro :title="t('media.title')" :description="t('media.library.description')" />

            <UploadDropzone multiple kind="any" @uploaded="onUploaded" />

            <div :class="selected ? detailLayoutClasses : undefined">
                <UiCard :title="tc('media.library.files_count', total)">
                    <template #actions>
                        <label class="search-field">
                            <UiIcon name="search" :size="14" />
                            <input v-model="search" type="search" :placeholder="t('common.actions.search')" :aria-label="t('media.search_file')" />
                        </label>
                    </template>

                    <MediaGrid v-if="medias.length" :medias="medias" :selected-id="selected?.id" @select="selected = $event" />
                    <EmptyState
                        v-else-if="isLoaded"
                        icon="image"
                        :title="search ? t('media.library.no_files_for', { search }) : t('media.library.empty')"
                        :description="t('media.library.empty_hint')"
                    />
                    <LoadMore v-if="hasMore" :shown="medias.length" :total="total" :is-loading="isLoadingMore" @more="loadMore" />
                </UiCard>

                <UiCard
                    v-if="selected"
                    :title="t('media.library.details')"
                    class="sticky top-4 max-lg:static [&_.ui-card-body]:flex [&_.ui-card-body]:flex-col [&_.ui-card-body]:gap-3.5"
                >
                    <template #actions>
                        <UiIconButton :label="t('media.library.close_details')" :title="t('common.actions.close')" @click="selected = null">
                            <UiIcon name="x" :size="14" />
                        </UiIconButton>
                    </template>

                    <FocalPointPicker v-if="selected.thumbnailUrl" :media="selected" @updated="onFocalPointUpdated" />
                    <MediaPreview
                        v-else
                        :media="selected"
                        class="max-h-60 w-full rounded-md object-contain not-[img]:h-32 [background:repeating-conic-gradient(var(--accent-soft)_0%_25%,var(--surface)_0%_50%)_50%/16px_16px]"
                    />
                    <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-sm">
                        <dt class="text-faint">{{ t('media.library.name') }}</dt>
                        <dd class="m-0 text-ink wrap-anywhere">{{ selected.name }}</dd>
                        <template v-if="selected.width && selected.height">
                            <dt class="text-faint">{{ t('media.library.dimensions') }}</dt>
                            <dd class="m-0 text-ink wrap-anywhere">{{ selected.width }} × {{ selected.height }} px</dd>
                        </template>
                        <dt class="text-faint">{{ t('media.library.size') }}</dt>
                        <dd class="m-0 text-ink wrap-anywhere">{{ formatBytes(selected.size) }}</dd>
                        <dt class="text-faint">{{ t('media.library.added') }}</dt>
                        <dd class="m-0 text-ink wrap-anywhere">{{ formatDateTime(selected.createdAt) }}</dd>
                    </dl>
                    <UiButton @click="copyUrl"><UiIcon name="link" :size="14" /> {{ copied ? t('media.library.url_copied') : t('media.library.copy_url') }}</UiButton>

                    <section v-if="selected.usages" class="flex flex-col gap-2 border-t border-line pt-3.5">
                        <h3 class="m-0 text-sm font-semibold text-ink">
                            {{ tc('media.library.used_in', selected.usages.length) }}
                        </h3>
                        <ul v-if="selected.usages.length" class="m-0 flex list-none flex-col gap-1 p-0">
                            <li v-for="usage in selected.usages" :key="`${usage.type}:${usage.id}`">
                                <RouterLink
                                    :to="usageLocation(usage)"
                                    class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm text-ink no-underline hover:bg-hover"
                                >
                                    <UiIcon :name="usage.icon" :size="14" class="shrink-0 text-faint" />
                                    <span class="min-w-0 flex-1 truncate">{{ usage.title }}</span>
                                    <span class="shrink-0 text-xs text-faint">{{ usage.isTrashed ? t('media.library.in_trash') : usage.moduleTitle }}</span>
                                </RouterLink>
                            </li>
                        </ul>
                        <UiButton variant="danger" :disabled="isDeleting || selected.usages.length > 0" @click="deleteSelected">
                            <UiIcon name="trash" :size="14" /> {{ selected.thumbnailUrl ? t('media.library.delete_image') : t('media.library.delete_file') }}
                        </UiButton>
                        <p v-if="selected.usages.length" class="m-0 text-xs text-faint">{{ selected.thumbnailUrl ? t('media.library.remove_before_deleting_image') : t('media.library.remove_before_deleting_file') }}</p>
                    </section>
                </UiCard>
            </div>
        </div>
    </main>
</template>
