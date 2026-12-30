<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BrandLogo from './components/BrandLogo.vue'
import SessionExpiredDialog from './components/SessionExpiredDialog.vue'
import UiIcon from './components/ui/UiIcon.vue'
import UiToaster from './components/ui/UiToaster.vue'
import UiIconButton from './components/ui/UiIconButton.vue'
import { NARROW_SCREEN, useMediaQuery } from './composables/useMediaQuery'
import { config } from './config'
import { initials as initialsOf } from './format'
import { t } from './i18n'
import { useEditorStore } from './stores/editor'
import { useModulesStore } from './stores/modules'
import { useSessionStore } from './stores/session'

const modulesStore = useModulesStore()
const session = useSessionStore()
const editor = useEditorStore()
const router = useRouter()
const route = useRoute()

/** On a narrow screen the navigation is a drawer, opened from the bar at the top. */
const isNarrow = useMediaQuery(NARROW_SCREEN)
const isDrawerOpen = ref(false)
const isDrawerShown = computed(() => isNarrow.value && isDrawerOpen.value)
const sidebar = ref<HTMLElement | null>(null)
const menuButton = ref<HTMLButtonElement | null>(null)

async function openDrawer(): Promise<void> {
    isDrawerOpen.value = true
    await nextTick()
    sidebar.value?.querySelector<HTMLElement>('nav a')?.focus()
}

async function closeDrawer(): Promise<void> {
    isDrawerOpen.value = false
    await nextTick()
    menuButton.value?.focus()
}

watch(() => route.path, () => (isDrawerOpen.value = false))
watch(isNarrow, () => (isDrawerOpen.value = false))
watch(isDrawerShown, (isShown) => document.documentElement.classList.toggle('overflow-hidden', isShown))

watch(
    // Nothing can be loaded before a required two-factor authentication is on.
    () => (session.mustTurnOnTwoFactor ? null : session.user),
    (user) => {
        if (user !== null) {
            modulesStore.loadModules()
        }
    },
    { immediate: true },
)

/** The editor takes the whole width, the other pages are centered: the footer follows. */
const isEditing = computed(() => ['module.create', 'module.edit'].includes(String(route.name)))

const canManageSettings = computed(() => config.hasSettings && session.user?.canManageSettings === true)

const initials = computed(() => initialsOf(session.user?.name ?? ''))

/** Utilities shared by every sidebar link; the current page is the one with `aria-current`. */
const navLinkClasses = [
    'nav-link group relative isolate flex h-9 items-center justify-between gap-2 rounded-md px-2.5 font-medium text-muted no-underline',
    'transition-[background,color] hover:not-aria-[current=page]:bg-nav-hover hover:not-aria-[current=page]:text-ink',
    'aria-[current=page]:text-white max-md:h-11',
]
const navLabelClasses = 'inline-flex min-w-0 items-center gap-2.5'
const navIconClasses = 'text-icon transition-[color] group-hover:group-not-aria-[current=page]:text-muted group-aria-[current=page]:text-brand'
const navCountClasses =
    'min-w-5.5 rounded-full bg-accent-soft px-1.5 py-px text-center text-xs font-medium text-muted tabular-nums'
const navGroupClasses = 'flex flex-col gap-0.5'
const navHeadingClasses = 'mb-1.5 px-2.5 text-xs font-medium text-faint'

async function logout(): Promise<void> {
    await session.logout()
    await router.replace({ name: 'login' })
}
</script>

<template>
    <div v-if="session.user && !$route.meta.isBare" class="grid min-h-full max-md:block" :class="editor.isPreviewBeside ? 'grid-cols-[minmax(0,1fr)]' : 'grid-cols-[var(--sidebar-width)_minmax(0,1fr)]'">
        <!-- Dark in both themes: the tokens used inside take their dark value. -->
        <div v-if="isNarrow" class="sidebar flex h-13 items-center gap-2 px-4 text-ink" :inert="isDrawerShown || undefined">
            <RouterLink :to="{ name: 'home' }" class="inline-flex items-baseline text-[19px] leading-none font-bold tracking-[-0.03em] no-underline" :aria-label="t('common.nav.home_label')">
                <BrandLogo />
            </RouterLink>
            <button
                ref="menuButton"
                type="button"
                class="-mr-2 ml-auto grid size-11 place-items-center rounded-md text-ink"
                :aria-label="t('common.nav.open_menu')"
                :aria-expanded="isDrawerOpen"
                aria-controls="main-navigation"
                @click="openDrawer"
            >
                <UiIcon name="menu" :size="20" />
            </button>
        </div>
        <Transition enter-active-class="transition-opacity duration-200" enter-from-class="opacity-0" leave-active-class="transition-opacity duration-150" leave-to-class="opacity-0">
            <div v-if="isDrawerShown" class="fixed inset-0 z-40 bg-[rgba(9,9,11,0.5)]" @click="closeDrawer" />
        </Transition>

        <!-- Visible at once when it opens, so its first link can take the focus; hidden after it slid away. -->
        <aside
            id="main-navigation"
            ref="sidebar"
            v-show="!editor.isPreviewBeside"
            class="sidebar sticky top-0 flex h-screen flex-col text-ink max-md:fixed max-md:left-0 max-md:z-50 max-md:h-dvh max-md:w-[min(300px,85vw)] max-md:duration-200 max-md:ease-out motion-reduce:transition-none"
            :class="isDrawerOpen ? 'max-md:transition-[translate]' : 'max-md:invisible max-md:-translate-x-full max-md:transition-[translate,visibility]'"
            @keydown.esc="isDrawerShown && closeDrawer()"
        >
            <div class="flex h-(--header-height) flex-none items-center px-5">
                <RouterLink
                    :to="{ name: 'home' }"
                    class="inline-flex items-baseline text-[19px] leading-none font-bold tracking-[-0.03em] no-underline"
                    :aria-label="t('common.nav.home_label')"
                    @click="isDrawerOpen = false"
                >
                    <BrandLogo />
                </RouterLink>
                <a
                    :href="config.siteUrl"
                    target="_blank"
                    rel="noopener"
                    class="ml-auto inline-flex items-center gap-1 rounded-sm px-1.5 py-1 text-xs font-medium text-muted no-underline transition-colors hover:bg-nav-hover hover:text-ink"
                    :title="t('common.nav.view_site_title')"
                >
                    {{ t('common.nav.view_site') }} <UiIcon name="external-link" :size="12" />
                </a>
                <button v-if="isNarrow" type="button" class="-mr-2.5 ml-1 grid size-11 place-items-center rounded-md text-ink" :aria-label="t('common.nav.close_menu')" @click="closeDrawer">
                    <UiIcon name="x" :size="18" />
                </button>
            </div>

            <nav class="flex flex-1 flex-col gap-5 overflow-y-auto px-3 pt-2 pb-4" :aria-label="t('common.nav.main')" @click="isDrawerOpen = false">
                <div :class="navGroupClasses">
                    <RouterLink :to="{ name: 'home' }" :class="navLinkClasses" :aria-current="$route.name === 'home' ? 'page' : undefined">
                        <span :class="navLabelClasses"><UiIcon name="layout-dashboard" :class="navIconClasses" /> {{ t('dashboard.title') }}</span>
                    </RouterLink>
                </div>

                <div :class="navGroupClasses">
                    <h3 :class="navHeadingClasses">{{ t('common.nav.contents') }}</h3>
                    <RouterLink
                        v-for="module in modulesStore.modules"
                        :key="module.name"
                        :to="modulesStore.moduleLocation(module)"
                        :class="navLinkClasses"
                        :aria-current="$route.params.module === module.name ? 'page' : undefined"
                    >
                        <span :class="navLabelClasses"><UiIcon :name="module.icon" :class="navIconClasses" /> {{ module.title }}</span>
                        <small v-if="!module.singleton" :class="navCountClasses">{{ module.count }}</small>
                    </RouterLink>
                </div>

                <div :class="navGroupClasses">
                    <h3 :class="navHeadingClasses">{{ t('common.nav.resources') }}</h3>
                    <RouterLink :to="{ name: 'media' }" :class="navLinkClasses" :aria-current="$route.name === 'media' ? 'page' : undefined">
                        <span :class="navLabelClasses"><UiIcon name="image" :class="navIconClasses" /> {{ t('common.nav.media') }}</span>
                    </RouterLink>
                </div>

                <div v-if="session.user.canManageUsers || canManageSettings" :class="navGroupClasses">
                    <h3 :class="navHeadingClasses">{{ t('common.nav.administration') }}</h3>
                    <RouterLink
                        v-if="canManageSettings"
                        :to="{ name: 'settings' }"
                        :class="navLinkClasses"
                        :aria-current="$route.name === 'settings' ? 'page' : undefined"
                    >
                        <span :class="navLabelClasses"><UiIcon name="settings" :class="navIconClasses" /> {{ t('settings.title') }}</span>
                    </RouterLink>
                    <RouterLink
                        v-if="session.user.canManageUsers"
                        :to="{ name: 'users' }"
                        :class="navLinkClasses"
                        :aria-current="$route.name === 'users' ? 'page' : undefined"
                    >
                        <span :class="navLabelClasses"><UiIcon name="users" :class="navIconClasses" /> {{ t('users.title') }}</span>
                    </RouterLink>
                </div>
            </nav>

            <div
                class="m-3 flex flex-none items-center gap-2.5 rounded-lg bg-nav-hover p-2.5"
            >
                <RouterLink
                    :to="{ name: 'account' }"
                    class="group -m-1 flex min-w-0 flex-1 items-center gap-2.5 rounded-md p-1 text-inherit no-underline transition-[background] aria-[current=page]:bg-nav-hover [&:hover]:bg-nav-hover"
                    :title="t('account.title')"
                    :aria-current="$route.name === 'account' ? 'page' : undefined"
                >
                    <span class="avatar" aria-hidden="true">{{ initials }}</span>
                    <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
                        <b class="truncate font-semibold text-strong group-aria-[current=page]:text-brand">{{ session.user.name }}</b>
                        <small class="truncate text-xs text-muted">{{ session.user.email }}</small>
                    </span>
                </RouterLink>
                <UiIconButton :label="t('common.nav.logout')" @click="logout">
                    <UiIcon name="log-out" :size="14" />
                </UiIconButton>
            </div>
        </aside>

        <!-- Keyed by path, not full path: a listing keeps its search and filters in the query and must not remount on each change. -->
        <div class="flex min-h-screen min-w-0 flex-col max-md:min-h-[calc(100dvh-52px)]" :inert="isDrawerShown || undefined">
            <RouterView :key="$route.path" class="flex-auto" />
            <footer v-if="!editor.isPreviewBeside" class="mx-auto flex w-full flex-none justify-between gap-4 pt-4 pb-6 text-xs text-muted max-md:px-4" :class="isEditing ? 'px-7' : 'max-w-[1560px] px-9'">
                <span>{{ t('common.footer.made_with') }}</span>
                <span v-if="session.user.version">{{ t('common.footer.version', { version: session.user.version }) }}</span>
            </footer>
        </div>
    </div>

    <!-- Only public pages render without a user, so a page never loads data while logged out. -->
    <RouterView v-else-if="$route.meta.isPublic || (session.user && $route.meta.isBare)" />

    <SessionExpiredDialog v-if="session.isExpired" />

    <UiToaster />
</template>
