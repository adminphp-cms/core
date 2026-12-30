<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import type { BlockSchema } from '../types'
import UiIcon from '../components/ui/UiIcon.vue'
import { t } from '../i18n'
import type { TextFormat } from './textBlocks'

/**
 * Menu of the blocks to insert, filtered by a search: its own field, or the text typed
 * after "/" in the appender of the editor (`query`). Arrows move, Enter inserts, Escape closes.
 */
const props = defineProps<{
    blocks: BlockSchema[]
    /** Shapes of the text itself, listed after the blocks. */
    formats?: TextFormat[]
    /** Search typed elsewhere; without it, the menu shows its own search field. */
    query?: string
}>()

const emit = defineEmits<{ choose: [block: BlockSchema]; format: [name: TextFormat['name']]; close: [] }>()

const ownQuery = ref('')
const activeIndex = ref(0)
const searchInput = ref<HTMLInputElement | null>(null)

const hasOwnSearch = computed(() => props.query === undefined)

function normalized(text: string): string {
    return text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim()
}

interface Entry {
    key: string
    title: string
    description: string
    icon: string
    startsFormats: boolean
    choose: () => void
}

const matches = computed<Entry[]>(() => {
    const search = normalized(hasOwnSearch.value ? ownQuery.value : (props.query ?? ''))
    const isMatch = (text: string): boolean => search === '' || normalized(text).includes(search)

    const blocks = props.blocks
        .filter((block) => isMatch(`${block.title} ${block.description} ${block.type}`))
        .map((block) => ({ key: block.type, title: block.title, description: block.description, icon: block.icon, startsFormats: false, choose: () => emit('choose', block) }))
    const formats = (props.formats ?? [])
        // A quote block, say, already offers what the format of the same name does.
        .filter((format) => isMatch(format.title) && !props.blocks.some((block) => block.title === format.title))
        .map((format, index) => ({ key: `format:${format.name}`, title: format.title, description: '', icon: format.icon, startsFormats: index === 0 && blocks.length > 0, choose: () => emit('format', format.name) }))

    return [...blocks, ...formats]
})

const list = ref<HTMLElement | null>(null)

/** Keeps the entry reached with the arrows in sight. */
watch(activeIndex, async () => {
    await nextTick()
    list.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' })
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
        matches.value[activeIndex.value]?.choose()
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
    <div class="w-72 rounded-md border border-ring-card bg-surface p-1 shadow-popover animate-[pop-in_150ms_var(--ease-snappy)]" @mousedown.prevent>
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

        <div ref="list" role="listbox" :aria-label="t('blocks.inserter.list')" class="max-h-80 overflow-y-auto">
            <template v-for="(entry, index) in matches" :key="entry.key">
                <hr v-if="entry.startsFormats" class="mx-2 my-1 border-0 border-t border-line" />
                <button
                    type="button"
                    role="option"
                    :aria-selected="index === activeIndex"
                    class="flex w-full items-center gap-3 rounded-sm border-none px-2.5 py-2 text-left text-ink aria-selected:bg-nav-hover"
                    @mousemove="activeIndex = index"
                    @click="entry.choose()"
                >
                    <UiIcon :name="entry.icon" :size="17" class="text-muted" />
                    <span class="min-w-0">
                        <b class="block text-sm font-medium">{{ entry.title }}</b>
                        <small v-if="entry.description" class="block truncate text-xs text-muted">{{ entry.description }}</small>
                    </span>
                </button>
            </template>

            <p v-if="matches.length === 0" class="px-2.5 py-3 text-sm text-faint">{{ t('blocks.inserter.no_match') }}</p>
        </div>
    </div>
</template>
