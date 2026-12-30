<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '../api'
import EmptyState from '../components/ui/EmptyState.vue'
import IconTile from '../components/ui/IconTile.vue'
import PageIntro from '../components/ui/PageIntro.vue'
import UiBadge from '../components/ui/UiBadge.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import UiIconButton from '../components/ui/UiIconButton.vue'
import { formatLongDate, formatRelative, initials } from '../format'
import { t } from '../i18n'
import { useModulesStore } from '../stores/modules'
import { useSessionStore } from '../stores/session'
import type { ActivityEntry, ResumeEntry } from '../types'

const modulesStore = useModulesStore()
const session = useSessionStore()

const activity = ref<ActivityEntry[]>([])
const isActivityLoaded = ref(false)
const toResume = ref<ResumeEntry[]>([])

const greeting = computed(() => {
    const hour = new Date().getHours()
    const firstName = (session.user?.name ?? '').split(/\s+/)[0]

    const period = hour >= 18 || hour < 5 ? 'evening' : 'morning'

    return firstName ? t(`dashboard.greeting.${period}_named`, { name: firstName }) : t(`dashboard.greeting.${period}`)
})

const today = formatLongDate(new Date())

onMounted(async () => {
    api.resume().then((entries) => (toResume.value = entries))
    activity.value = await api.activity()
    isActivityLoaded.value = true
})
</script>

<template>
    <main class="page">
        <header class="top">
            <div class="crumbs"><strong>{{ t('dashboard.title') }}</strong></div>
        </header>

        <div class="page-body">
            <PageIntro :title="greeting" :description="t('dashboard.intro', { date: today })" />

            <EmptyState
                v-if="modulesStore.modules.length === 0"
                icon="layout-grid"
                :title="t('dashboard.no_modules.title')"
                :description="t('dashboard.no_modules.description')"
            />

            <section v-if="toResume.length > 0" aria-labelledby="to-resume" class="flex flex-col gap-3">
                <div>
                    <h2 id="to-resume" class="text-lg font-semibold text-strong">{{ t('dashboard.resume.title') }}</h2>
                    <p class="text-sm text-muted">{{ t('dashboard.resume.description') }}</p>
                </div>
                <ul class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-4 max-md:grid-cols-1 max-md:gap-3">
                    <li
                        v-for="entry in toResume"
                        :key="`${entry.module}:${entry.itemId}`"
                        class="group relative flex flex-col overflow-hidden rounded-xl border border-ring-card bg-surface transition-[border-color] hover:border-ring-hover max-md:flex-row"
                    >
                        <img v-if="entry.coverUrl" :src="entry.coverUrl" alt="" class="aspect-[16/9] w-full bg-accent-soft object-cover max-md:aspect-auto max-md:w-28 max-md:flex-none" />
                        <span v-else class="grid aspect-[16/9] w-full place-items-center bg-accent-soft text-icon max-md:aspect-auto max-md:w-28 max-md:flex-none" aria-hidden="true"><UiIcon :name="entry.icon" :size="26" /></span>
                        <div class="flex min-w-0 flex-1 flex-col gap-2.5 p-4 max-md:p-3.5">
                            <RouterLink
                                :to="{ name: 'module.edit', params: { module: entry.module, id: entry.itemId } }"
                                class="stretched-link line-clamp-2 leading-[1.35] font-semibold text-strong no-underline transition-[color] group-hover:text-brand"
                            >{{ entry.title }}</RouterLink>
                            <p class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-1.5 text-sm text-faint">
                                <UiBadge :tone="entry.state === 'pending' ? 'warning' : 'neutral'" dot>{{ t(`dashboard.resume.${entry.state}`) }}</UiBadge>
                                <time :datetime="entry.at">{{ formatRelative(entry.at) }}</time>
                            </p>
                        </div>
                    </li>
                </ul>
            </section>

            <ul v-if="modulesStore.modules.length > 0" class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-4">
                <li v-for="module in modulesStore.modules" :key="module.name">
                    <UiCard
                        class="group h-full transition-[border-color] duration-[160ms] ease-out hover:border-ring-hover"
                        body-class="flex h-full flex-col gap-3.5"
                    >
                        <div class="flex items-center gap-2.5">
                            <IconTile :name="module.icon" />
                            <RouterLink :to="modulesStore.moduleLocation(module)" class="stretched-link min-w-0 flex-1 font-semibold text-strong no-underline transition-[color] group-hover:text-brand">
                                {{ module.title }}
                            </RouterLink>
                            <UiIconButton
                                v-if="!module.singleton"
                                :label="t('dashboard.modules.create_in', { module: module.title })" :to="{ name: 'module.create', params: { module: module.name } }">
                                <UiIcon name="plus" :size="14" />
                            </UiIconButton>
                        </div>

                        <p v-if="module.singleton" class="text-sm text-muted">{{ module.description }}</p>
                        <p v-else class="text-4xl leading-none font-semibold tracking-[-0.03em] text-strong tabular-nums">{{ module.count }}</p>

                        <div class="mt-auto flex flex-wrap gap-1.5">
                            <template v-if="module.singleton && module.counts">
                                <UiBadge v-if="module.counts.published > 0" tone="success" dot>{{ t('dashboard.modules.singleton.published') }}</UiBadge>
                                <UiBadge v-if="module.counts.unpublished > 0" dot>{{ t('dashboard.modules.singleton.unpublished') }}</UiBadge>
                                <UiBadge v-if="module.counts.pendingChanges > 0" tone="warning" dot>{{ t('dashboard.modules.singleton.pending_changes') }}</UiBadge>
                                <span v-if="module.count === 0" class="text-sm text-muted">{{ t('dashboard.modules.singleton.empty') }}</span>
                            </template>
                            <template v-else-if="module.counts">
                                <UiBadge v-if="module.counts.published > 0" tone="success" dot>{{ t('dashboard.modules.published', { count: module.counts.published }) }}</UiBadge>
                                <UiBadge v-if="module.counts.unpublished > 0" dot>{{ t('dashboard.modules.unpublished', { count: module.counts.unpublished }) }}</UiBadge>
                                <UiBadge v-if="module.counts.pendingChanges > 0" tone="warning" dot>{{ t('dashboard.modules.pending_changes', { count: module.counts.pendingChanges }) }}</UiBadge>
                                <span v-if="module.count === 0" class="text-sm text-muted">{{ t('dashboard.modules.empty') }}</span>
                            </template>
                            <span v-else class="text-sm text-muted">{{ module.description || t('dashboard.modules.default_description') }}</span>
                        </div>
                    </UiCard>
                </li>
            </ul>

            <UiCard :title="t('dashboard.activity.title')" :description="t('dashboard.activity.description')" :padded="false">
                <ol v-if="activity.length > 0" class="py-1.5">
                    <li
                        v-for="entry in activity"
                        :key="entry.id"
                        class="flex items-center gap-3 px-4.5 py-2.5 not-first:border-t not-first:border-t-line max-md:flex-wrap max-md:px-4 max-md:py-3"
                    >
                        <span class="avatar is-small" aria-hidden="true">{{ initials(entry.userName ?? '?') }}</span>
                        <p class="min-w-0 flex-1 text-muted max-md:basis-[calc(100%-40px)]">
                            <b class="font-semibold text-strong">{{ entry.userName ?? t('dashboard.activity.someone') }}</b>
                            {{ entry.action === 'published' ? t('dashboard.activity.published') : t('dashboard.activity.saved') }}
                            <RouterLink
                                :to="{ name: 'module.edit', params: { module: entry.module, id: entry.itemId } }"
                                class="font-medium text-strong no-underline hover:underline hover:underline-offset-3"
                            >{{ entry.itemTitle }}</RouterLink>
                            <span v-if="entry.via" class="text-faint"> · {{ t('dashboard.activity.via', { name: entry.via }) }}</span>
                        </p>
                        <UiBadge><UiIcon :name="entry.icon" :size="12" /> {{ entry.moduleTitle }}</UiBadge>
                        <time class="min-w-24 text-right text-sm whitespace-nowrap text-faint max-md:ml-auto max-md:min-w-0" :datetime="entry.at">{{ formatRelative(entry.at) }}</time>
                    </li>
                </ol>

                <EmptyState
                    v-else-if="isActivityLoaded"
                    icon="sparkles"
                    :title="t('dashboard.activity.empty_title')"
                    :description="t('dashboard.activity.empty_description')"
                />
            </UiCard>
        </div>
    </main>
</template>
