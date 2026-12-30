<script setup lang="ts">
import { computed } from 'vue'
import type { ItemSummary, ListingColumn } from '../../types'
import { t } from '../../i18n'
import ListingCell from './ListingCell.vue'

/** The listing on a narrow screen: a card per item instead of a row wider than the screen. */
const props = defineProps<{
    items: ItemSummary[]
    columns: ListingColumn[]
    module: string
    isTrash: boolean
    isSelectable: boolean
}>()

const selectedIds = defineModel<string[]>('selectedIds', { required: true })

const imageColumn = computed(() => props.columns.find((column) => column.type === 'image'))
const titleColumn = computed(() => props.columns.find((column) => column.type === 'title'))
const statusColumn = computed(() => props.columns.find((column) => column.type === 'status'))
const detailColumns = computed(() => props.columns.filter((column) => ![imageColumn.value, titleColumn.value, statusColumn.value].includes(column)))

/** Only what the item has: a card has no column to keep aligned. */
function detailsOf(item: ItemSummary): ListingColumn[] {
    return detailColumns.value.filter((column) => ![null, undefined, '', false].includes(item.cells[column.name] as null))
}
</script>

<template>
    <ul>
        <li
            v-for="item in items"
            :key="item.id"
            class="relative flex items-start gap-3 border-t border-line px-4 py-3.5 first:border-t-0"
            :class="{ 'bg-brand-soft/40': selectedIds.includes(item.id) }"
        >
            <span v-if="imageColumn" class="flex-none"><ListingCell :item="item" :column="imageColumn" :module="module" :is-trash="isTrash" /></span>
            <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                <p class="leading-[1.35] font-semibold break-words text-strong [&_a]:text-inherit [&_a]:no-underline">
                    <ListingCell v-if="titleColumn" :item="item" :column="titleColumn" :module="module" :is-trash="isTrash" />
                    <RouterLink v-else :to="{ name: 'module.edit', params: { module, id: item.id } }" class="stretched-link">{{ item.title }}</RouterLink>
                </p>
                <p v-if="statusColumn" class="flex flex-wrap gap-1.5"><ListingCell :item="item" :column="statusColumn" :module="module" :is-trash="isTrash" /></p>
                <dl v-if="detailsOf(item).length > 0" class="flex flex-col gap-0.5 text-sm text-muted">
                    <div v-for="column in detailsOf(item)" :key="column.name" class="flex items-center gap-1.5">
                        <dt class="flex-none text-faint">{{ column.label }}</dt>
                        <dd class="min-w-0 truncate"><ListingCell :item="item" :column="column" :module="module" :is-trash="isTrash" /></dd>
                    </div>
                </dl>
            </div>
            <!-- Wider than the box, so a finger does not open the item instead. -->
            <label v-if="isSelectable" class="relative z-10 -m-2.5 grid size-10 flex-none place-items-center">
                <input v-model="selectedIds" type="checkbox" :value="item.id" class="size-4.5 accent-[var(--brand)]" :aria-label="t('listing.select_item', { title: item.title })" />
            </label>
        </li>
    </ul>
</template>
