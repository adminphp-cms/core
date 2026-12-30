import { computed, ref, shallowRef } from 'vue'
import type { PageMeta } from '../types'

/**
 * A list loaded page after page, for the media library and the pickers: `load` starts it again
 * (a new search), `loadMore` adds what follows. Items added or removed in between shift the pages
 * of the server, so the page asked for comes from what is already shown.
 */
export function usePagedList<T extends { id: string }>(fetchPage: (page: number) => Promise<{ data: T[]; meta: PageMeta }>) {
    const items = shallowRef<T[]>([])
    const total = ref(0)
    const perPage = ref(1)
    const isLoaded = ref(false)
    const isLoadingMore = ref(false)
    const hasMore = computed(() => isLoaded.value && items.value.length < total.value)

    let requestNumber = 0

    async function load(): Promise<void> {
        const currentRequest = ++requestNumber
        isLoadingMore.value = false

        const response = await fetchPage(1)

        // An older request answering late must not replace the newer one.
        if (currentRequest === requestNumber) {
            items.value = response.data
            total.value = response.meta.total
            perPage.value = Math.max(response.meta.perPage, 1)
            isLoaded.value = true
        }
    }

    async function loadMore(): Promise<void> {
        if (isLoadingMore.value || !hasMore.value) {
            return
        }

        const currentRequest = requestNumber
        isLoadingMore.value = true

        try {
            const response = await fetchPage(Math.floor(items.value.length / perPage.value) + 1)

            if (currentRequest === requestNumber) {
                const knownIds = new Set(items.value.map((item) => item.id))
                items.value = [...items.value, ...response.data.filter((item) => !knownIds.has(item.id))]
                total.value = response.meta.total
            }
        } finally {
            if (currentRequest === requestNumber) {
                isLoadingMore.value = false
            }
        }
    }

    return { items, total, isLoaded, isLoadingMore, hasMore, load, loadMore }
}
