<script setup lang="ts">
import { ref, type VNode } from 'vue'
import { ApiError } from '../api'
import { useTwoFactorCode } from '../composables/useTwoFactorCode'
import { t } from '../i18n'
import { useSessionStore } from '../stores/session'
import UiButton from './ui/UiButton.vue'
import UiDialog from './ui/UiDialog.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'

/**
 * Asks for the password again (and the code, with two-factor authentication) over the current page
 * when the session has expired, so what is being written stays there. Closing it leads to the login page.
 */
const session = useSessionStore()

const dialog = ref<InstanceType<typeof UiDialog> | null>(null)
const password = ref('')
const error = ref<string | undefined>()
const isSubmitting = ref(false)
const needsCode = ref(false)

const { code, error: codeError, isSubmitting: isSendingCode, submit: submitCode } = useTwoFactorCode(
    () => session.resume(true),
    (message) => {
        needsCode.value = false
        error.value = message
    },
)

async function submit(): Promise<void> {
    if (session.user === null || isSubmitting.value) {
        return
    }

    isSubmitting.value = true
    error.value = undefined

    try {
        if (await session.login(session.user.email, password.value, false)) {
            session.resume(true)
        } else {
            password.value = ''
            needsCode.value = true
        }
    } catch (exception) {
        error.value = exception instanceof ApiError && (exception.status === 422 || exception.status === 429) ? (exception.errors.email?.[0] ?? exception.message) : t('auth.login.failed')
        password.value = ''
    } finally {
        isSubmitting.value = false
    }
}

const focusField = (field: VNode): void => (field.el as HTMLInputElement | null)?.focus()
</script>

<template>
    <UiDialog ref="dialog" :title="t('auth.expired.title')" :lead="t('auth.expired.lead')" width="420px" form @submit="needsCode ? submitCode() : submit()" @close="session.resume(false)">
        <UiField :label="t('common.fields.email')">
            <UiInput :model-value="session.user?.email ?? ''" type="email" autocomplete="username" readonly />
        </UiField>

        <UiField v-if="needsCode" key="code" :label="t('auth.two_factor.code')" :hint="t('auth.two_factor.code_hint')" :error="codeError">
            <UiInput v-model="code" type="text" autocomplete="one-time-code" autocapitalize="characters" required @vue:mounted="focusField" />
        </UiField>
        <UiField v-else key="password" :label="t('auth.password')" :error="error">
            <UiInput v-model="password" type="password" autocomplete="current-password" required autofocus />
        </UiField>

        <template #footer>
            <UiButton @click="dialog?.close()">{{ t('auth.expired.leave') }}</UiButton>
            <UiButton type="submit" variant="primary" :disabled="isSubmitting || isSendingCode">{{ isSubmitting || isSendingCode ? t('auth.login.submitting') : t('auth.login.submit') }}</UiButton>
        </template>
    </UiDialog>
</template>
