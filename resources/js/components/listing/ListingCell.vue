<script setup lang="ts">
import { formatDate, formatDateTime, visibilityBadges } from '../../format'
import { t } from '../../i18n'
import type { ItemSummary, ListingColumn } from '../../types'
import UiBadge from '../ui/UiBadge.vue'
import UiIcon from '../ui/UiIcon.vue'

/** Value of an item in a column, in the table as in the cards of a narrow screen. */
defineProps<{ item: ItemSummary; column: ListingColumn; module: string; isTrash: boolean }>()
</script>

<template>
    <span v-if="column.type === 'title' && isTrash" class="text-muted">{{ item.title }}</span>
    <template v-else-if="column.type === 'title'">
        <RouterLink :to="{ name: 'module.edit', params: { module, id: item.id } }" class="stretched-link">{{ item.title }}</RouterLink>
        <span v-if="item.lockedBy" class="relative ml-2 inline-flex items-center gap-1 text-xs whitespace-nowrap text-warning" :title="t('listing.locked_by', { name: item.lockedBy })">
            <UiIcon name="lock" :size="12" /> {{ item.lockedBy }}
        </span>
    </template>

    <UiBadge v-else-if="column.type === 'status' && isTrash">{{ t('listing.badges.trashed') }}</UiBadge>
    <template v-else-if="column.type === 'status'">
        <UiBadge v-if="item.visibility" :tone="visibilityBadges[item.visibility].tone" dot>{{ visibilityBadges[item.visibility].label }}</UiBadge>
        <UiBadge v-if="item.hasDraft" tone="warning">{{ t('listing.badges.pending') }}</UiBadge>
    </template>

    <template v-else-if="column.type === 'image'">
        <img v-if="item.cells[column.name]" :src="String(item.cells[column.name])" alt="" loading="lazy" class="h-11 w-16 max-w-none rounded-sm bg-accent-soft object-cover" />
        <span v-else class="block h-11 w-16 rounded-sm bg-accent-soft" aria-hidden="true" />
    </template>

    <UiIcon v-else-if="column.type === 'boolean'" :name="item.cells[column.name] ? 'check' : 'minus'" :size="14" :class="item.cells[column.name] ? 'text-ink' : 'text-faint'" />

    <span v-else-if="item.cells[column.name] === null || item.cells[column.name] === ''" class="text-faint">—</span>
    <template v-else-if="column.type === 'date'">{{ formatDate(String(item.cells[column.name])) }}</template>
    <template v-else-if="column.type === 'datetime'">{{ formatDateTime(String(item.cells[column.name])) }}</template>
    <template v-else>{{ item.cells[column.name] }}</template>
</template>
