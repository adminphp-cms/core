import { ref } from 'vue'
import { ApiError } from '../api'
import { t } from '../i18n'
import { useSessionStore } from '../stores/session'

/**
 * The code asked after the password. `onExpired` goes back to the password, which was given too long ago.
 */
export function useTwoFactorCode(onLoggedIn: () => unknown, onExpired: (message: string) => void) {
    const session = useSessionStore()
    const code = ref('')
    const error = ref<string | undefined>()
    const isSubmitting = ref(false)

    async function submit(): Promise<void> {
        if (isSubmitting.value) {
            return
        }

        isSubmitting.value = true
        error.value = undefined

        try {
            await session.giveCode(code.value)
            await onLoggedIn()
        } catch (exception) {
            code.value = ''

            if (exception instanceof ApiError && exception.errors.expired) {
                onExpired(exception.errors.expired[0])
            } else if (exception instanceof ApiError && (exception.status === 422 || exception.status === 429)) {
                error.value = exception.errors.code?.[0] ?? exception.message
            } else {
                error.value = t('auth.login.failed')
                throw exception
            }
        } finally {
            isSubmitting.value = false
        }
    }

    return { code, error, isSubmitting, submit }
}
