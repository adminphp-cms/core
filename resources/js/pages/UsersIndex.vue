<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '../api'
import UiBadge, { type BadgeTone } from '../components/ui/UiBadge.vue'
import PageIntro from '../components/ui/PageIntro.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import UserDialog from '../components/users/UserDialog.vue'
import { useToast } from '../composables/useToast'
import { formatRelative, initials } from '../format'
import { t, tc } from '../i18n'
import { useSessionStore } from '../stores/session'
import type { ManagedUser } from '../types'

const session = useSessionStore()

const users = ref<ManagedUser[]>([])
const isLoading = ref(true)
const search = ref('')
/** `null` invites a new user; `undefined` means the dialog is closed. */
const editedUser = ref<ManagedUser | null | undefined>(undefined)
const toast = useToast()

const statusBadges: Record<ManagedUser['status'], { label: string; tone: BadgeTone }> = {
    active: { label: t('users.statuses.active'), tone: 'success' },
    invited: { label: t('users.statuses.invited'), tone: 'warning' },
    deactivated: { label: t('users.statuses.deactivated'), tone: 'neutral' },
}

const filteredUsers = computed(() => {
    const query = search.value.trim().toLocaleLowerCase()

    return query === '' ? users.value : users.value.filter((user) => `${user.name} ${user.email}`.toLocaleLowerCase().includes(query))
})

onMounted(async () => {
    users.value = await api.users()
    isLoading.value = false
})

function saved(user: ManagedUser, message: string): void {
    const index = users.value.findIndex((existing) => existing.id === user.id)

    if (index === -1) {
        users.value = [...users.value, user].sort((a, b) => a.name.localeCompare(b.name))
    } else {
        users.value.splice(index, 1, user)
    }

    if (user.id === session.user?.id) {
        session.set({ ...session.user, name: user.name, email: user.email })
    }

    toast.success(message)
}
</script>

<template>
    <main class="page">
        <div class="page-body">
            <PageIntro :title="t('users.title')" :description="t('users.index.description')">
                <template #actions>
                    <UiButton variant="primary" @click="editedUser = null"><UiIcon name="user-plus" :size="14" /> {{ t('users.index.invite') }}</UiButton>
                </template>
            </PageIntro>

            <UiCard v-if="!isLoading" :title="tc('users.index.count', users.length)" :padded="false">
                <template #actions>
                    <label class="search-field">
                        <UiIcon name="search" :size="14" />
                        <input v-model="search" type="search" :placeholder="t('common.actions.search')" :aria-label="t('users.index.search_label')" />
                    </label>
                </template>

                <div class="table-scroll">
                    <table class="listing">
                        <thead>
                            <tr>
                                <th>{{ t('common.fields.name') }}</th>
                                <th class="max-md:hidden">{{ t('users.index.columns.role') }}</th>
                                <th>{{ t('users.index.columns.status') }}</th>
                                <th class="listing-date max-md:hidden">{{ t('users.index.columns.last_login') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="user in filteredUsers" :key="user.id">
                                <td>
                                    <span class="flex items-center gap-2.5 max-md:py-3" :class="{ 'opacity-55': user.status === 'deactivated' }">
                                        <span class="avatar is-small" aria-hidden="true">{{ initials(user.name) }}</span>
                                        <span class="flex min-w-0 flex-col">
                                            <button type="button" class="stretched-link link-button text-left text-base text-strong after:rounded-none" @click="editedUser = user">{{ user.name }}</button>
                                            <small class="text-xs break-all text-faint">{{ user.email }}</small>
                                            <small class="text-xs text-muted md:hidden">{{ user.roleLabel }}</small>
                                        </span>
                                        <UiBadge v-if="user.id === session.user?.id" tone="brand">{{ t('users.index.you') }}</UiBadge>
                                        <UiBadge v-if="user.hasTwoFactor" tone="neutral" :title="t('users.dialog.two_factor')">{{ t('users.index.two_factor') }}</UiBadge>
                                    </span>
                                </td>
                                <td class="max-md:hidden">{{ user.roleLabel }}</td>
                                <td class="listing-status">
                                    <UiBadge :tone="statusBadges[user.status].tone" dot>{{ statusBadges[user.status].label }}</UiBadge>
                                </td>
                                <td class="listing-date max-md:hidden">{{ user.lastLoginAt ? formatRelative(user.lastLoginAt) : t('users.index.never') }}</td>
                            </tr>
                            <tr v-if="filteredUsers.length === 0">
                                <td colspan="4" class="listing-empty">{{ t('users.index.no_match', { search }) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </UiCard>
        </div>

        <UserDialog v-if="editedUser !== undefined" :user="editedUser" :is-current-user="editedUser?.id === session.user?.id" @saved="saved" @close="editedUser = undefined" />

    </main>
</template>
