<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '../api'
import MediaPreview from '../components/media/MediaPreview.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import UiBadge from '../components/ui/UiBadge.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import UiIconButton from '../components/ui/UiIconButton.vue'
import { formatLongDate, formatRelative, initials } from '../format'
import { t, tc } from '../i18n'
import { useModulesStore } from '../stores/modules'
import { useSessionStore } from '../stores/session'
import type { ActivityEntry, ManagedUser, Media, ModuleSummary, ResumeEntry } from '../types'

const modulesStore = useModulesStore()
const session = useSessionStore()

/** A card shows the latest entries; its page has the rest. */
const SHOWN_ACTIVITIES = 6
const SHOWN_FILES = 6
const SHOWN_USERS = 5

const activity = ref<ActivityEntry[]>([])
const isActivityLoaded = ref(false)
const toResume = ref<ResumeEntry[]>([])
const isResumeLoaded = ref(false)
const files = ref<Media[]>([])
const fileCount = ref(0)
const areFilesLoaded = ref(false)
const users = ref<ManagedUser[]>([])
const lead = computed(() => toResume.value[0])
const others = computed(() => toResume.value.slice(1))
const creatableModules = computed(() => modulesStore.modules.filter((module) => !module.singleton))

/** Who came last, first; then who never did, such as the people just invited. */
const latestUsers = computed(() => [...users.value].sort((a, b) => (b.lastLoginAt ?? '').localeCompare(a.lastLoginAt ?? '')).slice(0, SHOWN_USERS))

const editLocation = (entry: { module: string; itemId: string }) => ({ name: 'module.edit', params: { module: entry.module, id: entry.itemId } })

/** Where a module stands, in a sentence: "24 live, 2 to publish". */
function summaryOf(module: ModuleSummary): string {
    if (module.count === 0) {
        return t(module.singleton ? 'dashboard.modules.singleton.empty' : 'dashboard.modules.empty')
    }

    if (!module.counts) {
        return module.singleton ? module.description : tc('listing.items_count', module.count)
    }

    const states = [
        ['published', module.counts.published],
        ['unpublished', module.counts.unpublished],
        ['pending_changes', module.counts.pendingChanges],
    ] as const

    return states
        .filter(([, count]) => count > 0)
        .map(([state, count]) => (module.singleton ? t(`dashboard.modules.singleton.${state}`) : t(`dashboard.modules.${state}`, { count })))
        .join(', ')
}

const greeting = computed(() => {
    const hour = new Date().getHours()
    const firstName = (session.user?.name ?? '').split(/\s+/)[0]

    const period = hour >= 18 || hour < 5 ? 'evening' : 'morning'

    return firstName ? t(`dashboard.greeting.${period}_named`, { name: firstName }) : t(`dashboard.greeting.${period}`)
})

const today = formatLongDate(new Date())

const cardLinkClass = 'font-medium text-ink no-underline hover:underline hover:underline-offset-3'

onMounted(() => {
    api.resume().then((entries) => {
        toResume.value = entries
        isResumeLoaded.value = true
    })
    api.activity().then((entries) => {
        activity.value = entries.slice(0, SHOWN_ACTIVITIES)
        isActivityLoaded.value = true
    })
    api.medias().then((response) => {
        files.value = response.data.slice(0, SHOWN_FILES)
        fileCount.value = response.meta.total
        areFilesLoaded.value = true
    })

    if (session.user?.canManageUsers) {
        api.users().then((everyone) => (users.value = everyone))
    }
})
</script>

<template>
    <main class="page">
        <div class="page-body">
            <!-- Quiet on purpose: the content to resume is the title of this page. -->
            <div class="flex flex-wrap items-baseline justify-between gap-x-6">
                <h1 class="text-xl font-semibold text-strong">{{ greeting }}</h1>
                <p class="text-muted">{{ today }}</p>
            </div>

            <EmptyState
                v-if="modulesStore.modules.length === 0"
                icon="layout-grid"
                :title="t('dashboard.no_modules.title')"
                :description="t('dashboard.no_modules.description')"
            />

            <template v-else>
                <!-- What was being written opens the page, as large as it will be read. -->
                <section v-if="lead" aria-labelledby="to-resume" class="@container animate-[appear_240ms_ease-out]">
                    <h2 id="to-resume" class="sr-only">{{ t('dashboard.resume.title') }}</h2>
                    <div class="grid gap-x-10 gap-y-8" :class="others.length > 0 ? '@4xl:grid-cols-[minmax(0,1fr)_300px]' : ''">
                        <article class="group relative flex min-w-0 flex-col gap-5">
                            <img
                                v-if="lead.coverUrl"
                                :src="lead.coverUrl"
                                :srcset="lead.coverSrcset ?? undefined"
                                sizes="(max-width: 760px) 100vw, 1100px"
                                alt=""
                                class="aspect-[2/1] max-h-[56vh] w-full rounded-lg bg-accent-soft object-cover"
                            />
                            <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4" :class="{ 'rounded-lg bg-surface px-8 pt-16 pb-8 shadow-(--page-shadow) max-md:px-5 max-md:pt-10 max-md:pb-5': !lead.coverUrl }">
                                <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-2">
                                    <RouterLink
                                        :to="editLocation(lead)"
                                        class="stretched-link text-5xl leading-[1.08] font-bold tracking-[-0.035em] text-pretty break-words text-strong no-underline max-md:text-3xl"
                                    >{{ lead.title }}</RouterLink>
                                    <p class="text-md text-muted">{{ t(`dashboard.resume.${lead.state}`) }}, <time :datetime="lead.at">{{ formatRelative(lead.at) }}</time></p>
                                </div>
                                <!-- The title is the link; this shows what it does. -->
                                <span class="inline-flex h-10 flex-none items-center gap-2 rounded-md bg-accent px-4.5 font-semibold text-accent-ink transition-opacity group-hover:opacity-86" aria-hidden="true">
                                    {{ t('dashboard.resume.continue') }}
                                </span>
                            </div>
                        </article>

                        <div v-if="others.length > 0">
                            <h3 class="mb-3 font-semibold text-strong">{{ t('dashboard.resume.others') }}</h3>
                            <ul class="flex flex-col gap-4">
                                <li v-for="entry in others" :key="`${entry.module}:${entry.itemId}`" class="group relative flex items-start gap-3.5">
                                    <img v-if="entry.coverUrl" :src="entry.coverUrl" alt="" class="h-16 w-24 flex-none rounded-md bg-accent-soft object-cover" />
                                    <span v-else class="grid h-16 w-24 flex-none place-items-center rounded-lg bg-surface text-icon" aria-hidden="true"><UiIcon :name="entry.icon" :size="20" /></span>
                                    <div class="min-w-0 flex-1">
                                        <RouterLink :to="editLocation(entry)" class="stretched-link line-clamp-2 leading-[1.35] font-semibold text-strong no-underline group-hover:underline group-hover:underline-offset-3">{{ entry.title }}</RouterLink>
                                        <p class="mt-1 text-sm text-muted">{{ t(`dashboard.resume.${entry.state}`) }}</p>
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>

                <section v-else-if="isResumeLoaded && creatableModules.length > 0" class="flex animate-[appear_240ms_ease-out] flex-col gap-5 rounded-lg bg-surface px-8 pt-16 pb-8 shadow-(--page-shadow) max-md:px-5 max-md:pt-10 max-md:pb-5">
                    <h2 class="text-5xl leading-[1.08] font-bold tracking-[-0.035em] text-balance text-strong max-md:text-3xl">{{ t('dashboard.resume.start') }}</h2>
                    <div class="flex flex-wrap gap-2">
                        <UiButton v-for="module in creatableModules" :key="module.name" size="lg" :to="{ name: 'module.create', params: { module: module.name } }" :aria-label="t('dashboard.modules.create_in', { module: module.title })">
                            <UiIcon name="plus" :size="15" /> {{ module.title }}
                        </UiButton>
                    </div>
                </section>

                <!-- Two columns that fill on their own, so a short card leaves no hole beside a long one. -->
                <div class="mt-6 grid items-start gap-5 lg:grid-cols-2 max-md:mt-2">
                    <div class="flex min-w-0 flex-col gap-5">
                        <UiCard :title="t('common.nav.contents')" :padded="false">
                            <ul class="divide-y divide-line">
                                <li v-for="module in modulesStore.modules" :key="module.name" class="group relative flex items-center gap-3 px-4.5 py-3 transition-[background] last:rounded-b-lg hover:bg-hover">
                                    <UiIcon :name="module.icon" :size="17" class="text-icon" />
                                    <div class="min-w-0 flex-1">
                                        <RouterLink :to="modulesStore.moduleLocation(module)" class="stretched-link font-semibold text-strong no-underline">{{ module.title }}</RouterLink>
                                        <p class="text-sm text-muted">{{ summaryOf(module) }}</p>
                                    </div>
                                    <UiIconButton
                                        v-if="!module.singleton"
                                        :label="t('dashboard.modules.create_in', { module: module.title })"
                                        :to="{ name: 'module.create', params: { module: module.name } }"
                                    >
                                        <UiIcon name="plus" :size="14" />
                                    </UiIconButton>
                                </li>
                            </ul>
                        </UiCard>

                        <UiCard :title="t('dashboard.files.title')">
                            <ul v-if="files.length > 0" class="grid grid-cols-3 gap-3">
                                <li v-for="file in files" :key="file.id" class="group relative min-w-0">
                                    <MediaPreview :media="file" class="aspect-[4/3] w-full rounded-sm bg-accent-soft object-cover" />
                                    <RouterLink :to="{ name: 'media', query: { file: file.id } }" class="stretched-link mt-1.5 block truncate text-sm text-ink no-underline group-hover:underline group-hover:underline-offset-3" :title="file.name">{{ file.name }}</RouterLink>
                                </li>
                            </ul>
                            <p v-else-if="areFilesLoaded" class="text-muted">{{ t('media.library.empty') }}</p>
                            <template #footer>
                                <RouterLink :to="{ name: 'media' }" :class="cardLinkClass">{{ files.length > 0 ? tc('dashboard.files.all', fileCount) : t('dashboard.files.add') }}</RouterLink>
                            </template>
                        </UiCard>
                    </div>

                    <div class="flex min-w-0 flex-col gap-5">
                        <UiCard :title="t('dashboard.activity.title')" :padded="false">
                            <ol v-if="activity.length > 0" class="divide-y divide-line">
                                <li v-for="entry in activity" :key="entry.id" class="flex items-baseline gap-4 px-4.5 py-3">
                                    <p class="min-w-0 flex-1 text-muted">
                                        {{ entry.userName ?? t('dashboard.activity.someone') }}
                                        {{ entry.action === 'published' ? t('dashboard.activity.published') : t('dashboard.activity.saved') }}
                                        <RouterLink :to="editLocation(entry)" class="font-semibold text-strong no-underline hover:underline hover:underline-offset-3">{{ entry.itemTitle }}</RouterLink>
                                        <template v-if="entry.via"> {{ t('dashboard.activity.via', { name: entry.via }) }}</template>
                                    </p>
                                    <time class="flex-none text-sm whitespace-nowrap text-muted" :datetime="entry.at">{{ formatRelative(entry.at) }}</time>
                                </li>
                            </ol>
                            <p v-else-if="isActivityLoaded" class="p-4.5 text-muted">{{ t('dashboard.activity.empty_description') }}</p>
                        </UiCard>

                        <UiCard v-if="users.length > 0" :title="t('users.title')" :padded="false">
                            <ul class="divide-y divide-line">
                                <li v-for="user in latestUsers" :key="user.id" class="flex items-center gap-3 px-4.5 py-2.5">
                                    <span class="avatar is-small" aria-hidden="true">{{ initials(user.name) }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-semibold text-strong">{{ user.name }}</p>
                                        <p class="text-sm text-muted">{{ user.roleLabel }}</p>
                                    </div>
                                    <UiBadge v-if="user.status !== 'active'" :tone="user.status === 'invited' ? 'warning' : 'neutral'" dot>{{ t(`users.statuses.${user.status}`) }}</UiBadge>
                                    <time v-else-if="user.lastLoginAt" class="flex-none text-sm whitespace-nowrap text-muted" :datetime="user.lastLoginAt" :title="t('users.index.columns.last_login')">{{ formatRelative(user.lastLoginAt) }}</time>
                                    <span v-else class="flex-none text-sm text-muted" :title="t('users.index.columns.last_login')">{{ t('users.index.never') }}</span>
                                </li>
                            </ul>
                            <template #footer>
                                <RouterLink :to="{ name: 'users' }" :class="cardLinkClass">{{ t('dashboard.users.manage') }}</RouterLink>
                            </template>
                        </UiCard>
                    </div>
                </div>
            </template>
        </div>
    </main>
</template>
