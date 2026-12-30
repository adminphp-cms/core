<script setup lang="ts">
import { computed, ref } from 'vue'
import { api, ApiError } from '../api'
import AccessTokensCard from '../components/account/AccessTokensCard.vue'
import TwoFactorCard from '../components/account/TwoFactorCard.vue'
import PageIntro from '../components/ui/PageIntro.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import { useTheme, type ThemePreference } from '../composables/useTheme'
import { useToast } from '../composables/useToast'
import { config } from '../config'
import { t } from '../i18n'
import { useSessionStore } from '../stores/session'
import type { ValidationErrors } from '../types'

const session = useSessionStore()

const name = ref(session.user?.name ?? '')
const email = ref(session.user?.email ?? '')
const profilePassword = ref('')
const profileErrors = ref<ValidationErrors>({})
const isSavingProfile = ref(false)

const currentPassword = ref('')
const newPassword = ref('')
const newPasswordConfirmation = ref('')
const passwordErrors = ref<ValidationErrors>({})
const revokeTokens = ref(false)
const isSavingPassword = ref(false)

/** Counts the times all access keys were revoked at once: their card then starts again, without them. */
const tokenRevocations = ref(0)

const toast = useToast()

const { preference: themePreference } = useTheme()

const themeOptions: { value: ThemePreference; label: string; icon: string }[] = [
    { value: 'auto', label: t('account.appearance.themes.auto'), icon: 'monitor' },
    { value: 'light', label: t('account.appearance.themes.light'), icon: 'sun' },
    { value: 'dark', label: t('account.appearance.themes.dark'), icon: 'moon' },
]

const themeButtonClass = [
    'flex h-full items-center gap-1.5 rounded-sm border border-transparent px-3',
    'text-sm font-medium text-muted transition-[background,color]',
    'hover:not-aria-pressed:text-ink aria-pressed:border-ring-control aria-pressed:bg-surface aria-pressed:text-strong',
]

const isEmailChanged = computed(() => email.value.trim().toLocaleLowerCase() !== session.user?.email)

function errorsFrom(exception: unknown): ValidationErrors {
    if (exception instanceof ApiError && exception.status === 422) {
        return exception.errors
    }

    if (exception instanceof ApiError && exception.status === 429) {
        return { form: [t('common.errors.too_many_attempts')] }
    }

    throw exception
}

async function saveProfile(): Promise<void> {
    isSavingProfile.value = true
    profileErrors.value = {}

    try {
        const user = await api.updateAccount({
            name: name.value,
            email: email.value,
            ...(isEmailChanged.value ? { current_password: profilePassword.value } : {}),
        })

        session.set(user)
        email.value = user.email
        profilePassword.value = ''
        toast.success(t('account.profile.saved'))
    } catch (exception) {
        profileErrors.value = errorsFrom(exception)
    } finally {
        isSavingProfile.value = false
    }
}

async function savePassword(): Promise<void> {
    passwordErrors.value = {}

    if (newPassword.value !== newPasswordConfirmation.value) {
        passwordErrors.value = { password: [t('account.password.mismatch')] }

        return
    }

    isSavingPassword.value = true

    try {
        session.set(
            await api.updatePassword({
                current_password: currentPassword.value,
                password: newPassword.value,
                password_confirmation: newPasswordConfirmation.value,
                revokeTokens: revokeTokens.value,
            }),
        )

        if (revokeTokens.value) {
            tokenRevocations.value++
        }

        revokeTokens.value = false
        currentPassword.value = ''
        newPassword.value = ''
        newPasswordConfirmation.value = ''
        toast.success(t('account.password.saved'))
    } catch (exception) {
        passwordErrors.value = errorsFrom(exception)
    } finally {
        isSavingPassword.value = false
    }
}
</script>

<template>
    <main class="page">
        <div class="page-body max-w-[760px]">
            <PageIntro :title="t('account.title')" :description="t(session.user?.role === 'admin' ? 'account.intro.admin' : 'account.intro.editor')" />

            <UiCard :title="t('account.profile.title')" :description="t('account.profile.description')">
                <form class="flex max-w-[420px] flex-col gap-4" @submit.prevent="saveProfile">
                    <UiField :label="t('common.fields.name')" :error="profileErrors.name?.[0]">
                        <UiInput v-model="name" type="text" autocomplete="name" required maxlength="255" />
                    </UiField>

                    <UiField :label="t('common.fields.email')" :error="profileErrors.email?.[0]">
                        <UiInput v-model="email" type="email" autocomplete="email" required maxlength="255" />
                    </UiField>

                    <UiField v-if="isEmailChanged" :label="t('account.profile.current_password')" :hint="t('account.profile.current_password_hint')" :error="profileErrors.current_password?.[0]">
                        <UiInput v-model="profilePassword" type="password" autocomplete="current-password" required />
                    </UiField>

                    <p v-if="profileErrors.form" class="field-error" role="alert">{{ profileErrors.form[0] }}</p>

                    <div class="flex gap-2">
                        <UiButton type="submit" variant="primary" :disabled="isSavingProfile">{{ isSavingProfile ? t('common.actions.saving') : t('common.actions.save') }}</UiButton>
                    </div>
                </form>
            </UiCard>

            <UiCard :title="t('account.appearance.title')" :description="t('account.appearance.description')">
                <div class="flex h-9 w-fit gap-0.5 rounded-md bg-accent-soft p-[3px]" role="group" :aria-label="t('account.appearance.theme_label')">
                    <button
                        v-for="option in themeOptions"
                        :key="option.value"
                        type="button"
                        :class="themeButtonClass"
                        :aria-pressed="themePreference === option.value"
                        @click="themePreference = option.value"
                    >
                        <UiIcon :name="option.icon" :size="14" /> {{ option.label }}
                    </button>
                </div>
            </UiCard>

            <UiCard :title="t('account.password.title')" :description="t('account.password.description')">
                <form class="flex max-w-[420px] flex-col gap-4" @submit.prevent="savePassword">
                    <!-- Lets password managers tie the new password to this account. -->
                    <input :value="session.user?.email" type="email" autocomplete="username" hidden />

                    <UiField :label="t('account.password.current')" :error="passwordErrors.current_password?.[0]">
                        <UiInput v-model="currentPassword" type="password" autocomplete="current-password" required />
                    </UiField>

                    <UiField :label="t('account.password.new')" :hint="t('account.password.new_hint')">
                        <UiInput v-model="newPassword" type="password" autocomplete="new-password" minlength="8" required />
                    </UiField>

                    <UiField :label="t('account.password.confirm')" :error="passwordErrors.password?.[0]">
                        <UiInput v-model="newPasswordConfirmation" type="password" autocomplete="new-password" minlength="8" required />
                    </UiField>

                    <label v-if="config.mcp" class="flex items-start gap-2.5">
                        <input v-model="revokeTokens" type="checkbox" class="mt-0.5 flex-none" />
                        <span class="flex flex-col gap-0.5">
                            <span class="text-sm font-medium text-ink">{{ t('account.two_factor.revoke_tokens') }}</span>
                            <small class="text-xs text-faint">{{ t('account.password.revoke_tokens_hint') }}</small>
                        </span>
                    </label>

                    <p v-if="passwordErrors.form" class="field-error" role="alert">{{ passwordErrors.form[0] }}</p>

                    <div class="flex gap-2">
                        <UiButton type="submit" variant="primary" :disabled="isSavingPassword">{{ isSavingPassword ? t('common.actions.saving') : t('account.password.submit') }}</UiButton>
                    </div>
                </form>
            </UiCard>

            <TwoFactorCard @tokens-revoked="tokenRevocations++" />

            <AccessTokensCard :key="tokenRevocations" v-if="config.mcp" :mcp="config.mcp" />
        </div>

    </main>
</template>
