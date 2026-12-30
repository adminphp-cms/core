<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import type { BlockSchema } from '../types'
import UiIcon from '../components/ui/UiIcon.vue'
import { t } from '../i18n'

/**
 * Menu of the blocks to insert, filtered by a search: its own field, or the text typed
 * after "/" in the appender of the editor (`query`). Arrows move, Enter inserts, Escape closes.
 */
const props = defineProps<{
    blocks: BlockSchema[]
    /** Search typed elsewhere; without it, the menu shows its own search field. */
    query?: string
}>()

const emit = defineEmits<{ choose: [block: BlockSchema]; close: [] }>()

const ownQuery = ref('')
const activeIndex = ref(0)
const searchInput = ref<HTMLInputElement | null>(null)

const hasOwnSearch = computed(() => props.query === undefined)

function normalized(text: string): string {
    return text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim()
}

const matches = computed(() => {
    const search = normalized(hasOwnSearch.value ? ownQuery.value : (props.query ?? ''))

    return search === '' ? props.blocks : props.blocks.filter((block) => normalized(`${block.title} ${block.description} ${block.type}`).includes(search))
})

watch(matches, () => (activeIndex.value = 0))

/** Keys of the search: also called by the appender, which keeps the focus while the menu is open. */
function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault()
        const count = matches.value.length

        if (count > 0) {
            activeIndex.value = (activeIndex.value + (event.key === 'ArrowDown' ? 1 : count - 1)) % count
        }
    } else if (event.key === 'Enter') {
        event.preventDefault()
        const block = matches.value[activeIndex.value]

        if (block) {
            emit('choose', block)
        }
    } else if (event.key === 'Escape') {
        event.preventDefault()
        emit('close')
    }
}

const hasMatches = computed(() => matches.value.length > 0)

defineExpose({ onKeydown, hasMatches })

onMounted(() => searchInput.value?.focus())
</script>

<template>
    <div class="w-72 rounded-lg border border-ring-card bg-surface p-1 shadow-popover animate-[pop-in_150ms_var(--ease-snappy)]" @mousedown.prevent>
        <label v-if="hasOwnSearch" class="mb-1 flex h-9 items-center gap-2 border-b border-line px-2.5 text-icon" @mousedown.stop>
            <UiIcon name="search" :size="14" />
            <input
                ref="searchInput"
                v-model="ownQuery"
                type="text"
                class="min-w-0 flex-1 border-none bg-transparent p-0 font-sans text-sm text-ink outline-none placeholder:text-faint"
                :placeholder="t('blocks.inserter.search')"
                :aria-label="t('blocks.inserter.search')"
                @keydown="onKeydown"
            />
        </label>

        <div role="listbox" :aria-label="t('blocks.inserter.list')" class="max-h-80 overflow-y-auto">
            <button
                v-for="(block, index) in matches"
                :key="block.type"
                type="button"
                role="option"
                :aria-selected="index === activeIndex"
                class="flex w-full items-center gap-3 rounded-md border-none px-2.5 py-2 text-left text-ink aria-selected:bg-nav-hover"
                @mouseenter="activeIndex = index"
                @click="emit('choose', block)"
            >
                <span class="grid size-8 flex-none place-items-center rounded-md border border-line text-icon"><UiIcon :name="block.icon" :size="16" /></span>
                <span class="min-w-0">
                    <b class="block text-sm font-medium">{{ block.title }}</b>
                    <small v-if="block.description" class="block truncate text-xs text-muted">{{ block.description }}</small>
                </span>
            </button>

            <p v-if="matches.length === 0" class="px-2.5 py-3 text-sm text-faint">{{ t('blocks.inserter.no_match') }}</p>
        </div>
    </div>
</template>
