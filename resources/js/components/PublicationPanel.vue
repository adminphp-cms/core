<script setup lang="ts">
import { ref, watch } from 'vue'
import { formatDateTime, visibilityBadges } from '../format'
import type { Publication, RevisionSummary } from '../types'
import UiBadge from './ui/UiBadge.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'
import UiIcon from './ui/UiIcon.vue'

defineProps<{
    publication: Publication | null
    revisions: RevisionSummary[]
    /** Whether the module keeps the published versions (HasRevisions). */
    hasRevisions: boolean
    isBusy: boolean
}>()

const publishStartAt = defineModel<string>('publishStartAt', { required: true })
const publishEndAt = defineModel<string>('publishEndAt', { required: true })

const emit = defineEmits<{
    unpublish: []
    discardDraft: []
    restore: [revisionId: string]
}>()

const formatDate = formatDateTime

/** The publication window stays folded until it is used. */
const isScheduling = ref(publishStartAt.value !== '' || publishEndAt.value !== '')
watch([publishStartAt, publishEndAt], ([start, end]) => {
    if (start !== '' || end !== '') {
        isScheduling.value = true
    }
})

/**
 * Side column of the form: the publication of a publishable content, the fields shown
 * in the side column (the `settings` slot) and the published versions.
 *
 * Sticky column beside the canvas, back in the flow under it on narrow screens. Cards stack their content. */
const inspectorClass = [
    'sticky top-(--header-height) flex h-[calc(100vh-var(--header-height))] flex-col gap-4 overflow-y-auto py-8 pr-7 text-sm',
    '[&>section>div]:flex [&>section>div]:flex-col [&>section>div]:gap-3',
    'max-xl:static max-xl:h-auto max-xl:px-7 max-xl:pt-0 max-xl:pb-12 max-md:px-3',
]
const dateInputClass = [
    'h-8.5 rounded-md border border-ring-control bg-surface px-2.5 font-sans text-sm leading-none font-normal text-ink',
    'focus:border-brand focus:outline-3 focus:outline-offset-0 focus:outline-brand-soft',
]
</script>

<template>
    <aside :class="inspectorClass" aria-label="Réglages du contenu">
        <!-- Settings of the selected block, put here by the block editor. -->
        <div id="adminphp-block-settings" class="empty:hidden" />

        <UiCard v-if="publication" title="Publication">
            <template #actions>
                <UiBadge :tone="visibilityBadges[publication.visibility].tone" dot>{{ visibilityBadges[publication.visibility].label }}</UiBadge>
            </template>

            <p v-if="publication.hasDraft" class="text-muted">
                Des modifications enregistrées attendent d’être publiées<template v-if="publication.draftUpdatedAt">
                    ({{ formatDate(publication.draftUpdatedAt) }}<template v-if="publication.draftUpdatedBy">, {{ publication.draftUpdatedBy }}</template>)</template
                >.
            </p>
            <p v-else-if="publication.publishedAt" class="text-muted">Publié pour la première fois le {{ formatDate(publication.publishedAt) }}.</p>

            <button v-if="!isScheduling" type="button" class="link-button inline-flex w-fit items-center gap-1.5" :disabled="isBusy" @click="isScheduling = true">
                <UiIcon name="calendar" :size="14" /> Programmer la publication
            </button>

            <template v-else>
                <label class="flex flex-col gap-1.5 font-medium text-muted">
                    <span>Visible à partir du</span>
                    <input v-model="publishStartAt" type="datetime-local" :class="dateInputClass" :disabled="isBusy" />
                </label>

                <label class="flex flex-col gap-1.5 font-medium text-muted">
                    <span>Jusqu’au</span>
                    <input v-model="publishEndAt" type="datetime-local" :class="dateInputClass" :disabled="isBusy" />
                </label>

                <p class="text-xs text-faint">Appliquées à la prochaine publication. Vides : en ligne tout de suite, sans fin.</p>
            </template>

            <div class="flex flex-col gap-2">
                <UiButton v-if="publication.hasDraft" :disabled="isBusy" @click="emit('discardDraft')">
                    Abandonner les modifications
                </UiButton>
                <UiButton v-if="publication.status === 'published'" variant="danger" :disabled="isBusy" @click="emit('unpublish')">
                    Dépublier
                </UiButton>
            </div>
        </UiCard>

        <UiCard v-if="$slots.settings">
            <div class="flex flex-col gap-4"><slot name="settings" /></div>
        </UiCard>

        <UiCard v-if="publication && hasRevisions" title="Versions publiées">
            <template #actions>
                <UiIcon name="history" :size="14" class="text-icon" />
            </template>

            <p v-if="revisions.length === 0" class="text-muted">Aucune version publiée pour l’instant.</p>

            <ol v-else class="m-0 list-none p-0">
                <li
                    v-for="(revision, index) in revisions"
                    :key="revision.id"
                    class="flex items-baseline justify-between gap-2 border-b border-line py-2.5 tabular-nums first:pt-0 last:pb-0 last:[border-bottom:0]"
                >
                    <span>
                        {{ formatDate(revision.createdAt) }}
                        <small class="block text-xs text-faint">
                            <template v-if="revision.userName">{{ revision.userName }}</template>
                            <template v-if="revision.userName && index === 0"> · </template>
                            <template v-if="index === 0">dernière publiée</template>
                        </small>
                    </span>
                    <button type="button" class="link-button" :disabled="isBusy" @click="emit('restore', revision.id)">Restaurer</button>
                </li>
            </ol>
        </UiCard>
    </aside>
</template>
