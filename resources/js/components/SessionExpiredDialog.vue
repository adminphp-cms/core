<script setup lang="ts">
import { ref } from 'vue'
import { ApiError } from '../api'
import { t } from '../i18n'
import { useSessionStore } from '../stores/session'
import UiButton from './ui/UiButton.vue'
import UiDialog from './ui/UiDialog.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'

/**
 * Asks for the password again over the current page when the session has expired, so what is
 * being written stays there. Closing it leads to the login page.
 */
const session = useSessionStore()

const dialog = ref<InstanceType<typeof UiDialog> | null>(null)
const password = ref('')
const error = ref<string | undefined>()
const isSubmitting = ref(false)

async function submit(): Promise<void> {
    if (session.user === null || isSubmitting.value) {
        return
    }

    isSubmitting.value = true
    error.value = undefined

    try {
        await session.login(session.user.email, password.value, false)
        session.resume(true)
    } catch (exception) {
        error.value = exception instanceof ApiError && (exception.status === 422 || exception.status === 429) ? (exception.errors.email?.[0] ?? exception.message) : t('auth.login.failed')
        password.value = ''
    } finally {
        isSubmitting.value = false
    }
}
</script>

<template>
    <UiDialog ref="dialog" :title="t('auth.expired.title')" :lead="t('auth.expired.lead')" width="420px" form @submit="submit" @close="session.resume(false)">
        <UiField :label="t('common.fields.email')">
            <UiInput :model-value="session.user?.email ?? ''" type="email" autocomplete="username" readonly />
        </UiField>

        <UiField :label="t('auth.password')" :error="error">
            <UiInput v-model="password" type="password" autocomplete="current-password" required autofocus />
        </UiField>

        <template #footer>
            <UiButton @click="dialog?.close()">{{ t('auth.expired.leave') }}</UiButton>
            <UiButton type="submit" variant="primary" :disabled="isSubmitting">{{ isSubmitting ? t('auth.login.submitting') : t('auth.login.submit') }}</UiButton>
        </template>
    </UiDialog>
</template>
