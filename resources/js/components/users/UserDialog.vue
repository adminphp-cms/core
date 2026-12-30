<script setup lang="ts">
import { computed, ref, type VNode } from 'vue'
import { api, ApiError } from '../../api'
import { t } from '../../i18n'
import type { ManagedUser, UserRole, ValidationErrors } from '../../types'
import UiButton from '../ui/UiButton.vue'
import UiDialog from '../ui/UiDialog.vue'
import UiField from '../ui/UiField.vue'
import UiIcon from '../ui/UiIcon.vue'
import UiInput from '../ui/UiInput.vue'

/**
 * Invites a new user (no `user` given) or edits one: name, email, role,
 * plus resending the invitation and deactivating or reactivating.
 */
const props = defineProps<{ user: ManagedUser | null; isCurrentUser: boolean }>()

const emit = defineEmits<{
    close: []
    saved: [user: ManagedUser, message: string]
}>()

const roles: { value: UserRole; label: string; description: string }[] = [
    { value: 'editor', label: t('users.roles.editor'), description: t('users.dialog.role_descriptions.editor') },
    { value: 'admin', label: t('users.roles.admin'), description: t('users.dialog.role_descriptions.admin') },
]

const dialog = ref<InstanceType<typeof UiDialog> | null>(null)
const name = ref(props.user?.name ?? '')
const email = ref(props.user?.email ?? '')
const role = ref<UserRole>(props.user?.role ?? 'editor')
const errors = ref<ValidationErrors>({})
const busyAction = ref<string | null>(null)
const isResettingTwoFactor = ref(false)
const password = ref('')

const isInvite = computed(() => props.user === null)

async function run(action: string, call: () => Promise<ManagedUser>, message: string): Promise<void> {
    busyAction.value = action
    errors.value = {}

    try {
        const user = await call()
        emit('saved', user, message)
        dialog.value?.close()
    } catch (exception) {
        if (exception instanceof ApiError && exception.status === 422) {
            errors.value = exception.errors
        } else if (exception instanceof ApiError && exception.status === 429) {
            errors.value = { user: [t('common.errors.too_many_attempts')] }
        } else {
            errors.value = { user: [t('users.dialog.save_failed')] }
            throw exception
        }
    } finally {
        busyAction.value = null
    }
}

function resetTwoFactor(): Promise<void> {
    return run('two-factor', () => api.resetUserTwoFactor(props.user!.id, password.value), t('users.dialog.two_factor_reset', { name: props.user!.name }))
}

function submit(): Promise<void> {
    // Enter in the password field resets, it does not save the rest of the form.
    if (isResettingTwoFactor.value) {
        return resetTwoFactor()
    }

    const values = { name: name.value, email: email.value, role: role.value }

    return props.user === null
        ? run('save', () => api.inviteUser(values), t('users.dialog.invitation_sent', { email: values.email }))
        : run('save', () => api.updateUser(props.user!.id, values), t('users.dialog.saved'))
}

function resendInvitation(): Promise<void> {
    return run('invite', () => api.resendInvitation(props.user!.id), t('users.dialog.invitation_resent', { email: props.user!.email }))
}

function toggleActivation(): Promise<void> {
    const user = props.user!

    return user.status === 'deactivated'
        ? run('activation', () => api.activateUser(user.id), t('users.dialog.activated', { name: user.name }))
        : run('activation', () => api.deactivateUser(user.id), t('users.dialog.deactivated', { name: user.name }))
}

const focusField = (field: VNode): void => (field.el as HTMLInputElement | null)?.focus()
</script>

<template>
    <UiDialog
        ref="dialog"
        :title="isInvite ? t('users.dialog.title_invite') : t('users.dialog.title_edit')"
        title-id="user-dialog-title"
        :lead="isInvite ? t('users.dialog.lead_invite') : undefined"
        form
        @submit="submit"
        @close="emit('close')"
    >
        <UiField :label="t('common.fields.name')" :error="errors.name?.[0]">
            <UiInput v-model="name" type="text" autocomplete="off" required maxlength="255" />
        </UiField>

        <UiField :label="t('common.fields.email')" :error="errors.email?.[0]">
            <UiInput v-model="email" type="email" autocomplete="off" required maxlength="255" />
        </UiField>

        <UiField
            as="fieldset"
            :label="t('users.dialog.role')"
            :hint="isCurrentUser ? t('users.dialog.own_role_hint') : undefined"
            :error="errors.role?.[0]"
            :disabled="isCurrentUser"
        >
            <div class="grid grid-cols-2 gap-2 max-sm:grid-cols-1">
                <label
                    v-for="option in roles"
                    :key="option.value"
                    class="relative flex cursor-pointer flex-col gap-0.5 rounded-md border px-3 py-2.5 transition-[background,border-color] has-[input:focus-visible]:border-brand has-[input:focus-visible]:outline-3 has-[input:focus-visible]:outline-brand-soft in-[fieldset:disabled]:cursor-not-allowed in-[fieldset:disabled]:opacity-60"
                    :class="role === option.value ? 'border-brand-ring bg-brand-soft' : 'border-ring-control hover:bg-hover'"
                >
                    <input v-model="role" type="radio" name="role" :value="option.value" class="pointer-events-none absolute opacity-0" />
                    <b class="font-semibold" :class="role === option.value ? 'text-brand' : 'text-strong'">{{ option.label }}</b>
                    <small class="text-xs text-muted">{{ option.description }}</small>
                </label>
            </div>
        </UiField>

        <div v-if="user?.hasTwoFactor && !isCurrentUser" class="flex flex-col gap-3 rounded-md border border-ring-control bg-sunken p-3">
            <div class="flex items-center justify-between gap-3">
                <span class="flex flex-col gap-0.5">
                    <b class="text-sm font-medium text-ink">{{ t('users.dialog.two_factor') }}</b>
                    <small class="text-xs text-muted">{{ t('users.dialog.two_factor_hint') }}</small>
                </span>
                <UiButton v-if="!isResettingTwoFactor" variant="danger" @click="isResettingTwoFactor = true">{{ t('users.dialog.reset_two_factor') }}</UiButton>
            </div>
            <template v-if="isResettingTwoFactor">
                <UiField :label="t('users.dialog.own_password')" :error="errors.current_password?.[0]">
                    <UiInput v-model="password" type="password" autocomplete="current-password" required @vue:mounted="focusField" />
                </UiField>
                <div class="flex gap-2">
                    <UiButton type="submit" variant="danger" :disabled="busyAction !== null">{{ t('users.dialog.reset_two_factor') }}</UiButton>
                    <UiButton @click="isResettingTwoFactor = false">{{ t('common.actions.cancel') }}</UiButton>
                </div>
            </template>
        </div>

        <p v-if="errors.user" class="field-error" role="alert">{{ errors.user[0] }}</p>

        <template v-if="user && !isCurrentUser" #footer-start>
            <UiButton v-if="user.status === 'invited'" :disabled="busyAction !== null" @click="resendInvitation">
                <UiIcon name="send" :size="14" /> {{ busyAction === 'invite' ? t('common.actions.sending') : t('users.dialog.resend_invitation') }}
            </UiButton>
            <UiButton :variant="user.status !== 'deactivated' ? 'danger' : 'default'" :disabled="busyAction !== null" @click="toggleActivation">
                {{ user.status === 'deactivated' ? t('users.dialog.reactivate') : t('users.dialog.deactivate') }}
            </UiButton>
        </template>

        <template #footer>
            <UiButton @click="dialog?.close()">{{ t('common.actions.cancel') }}</UiButton>
            <UiButton v-if="!isResettingTwoFactor" type="submit" variant="primary" :disabled="busyAction !== null">
                <template v-if="isInvite"><UiIcon name="send" :size="14" /> {{ busyAction === 'save' ? t('common.actions.sending') : t('users.dialog.send_invitation') }}</template>
                <template v-else>{{ busyAction === 'save' ? t('common.actions.saving') : t('common.actions.save') }}</template>
            </UiButton>
        </template>
    </UiDialog>
</template>
