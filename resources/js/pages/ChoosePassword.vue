<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, ApiError } from '../api'
import BrandLogo from '../components/BrandLogo.vue'
import TwoFactorForm from '../components/TwoFactorForm.vue'
import { config } from '../config'
import { t } from '../i18n'
import { useSessionStore } from '../stores/session'
import UiButton from '../components/ui/UiButton.vue'

/**
 * Where a user chooses their password, from an invitation or a "forgotten password" link.
 */
const props = defineProps<{ isInvitation: boolean }>()

const route = useRoute()
const router = useRouter()
const session = useSessionStore()

const email = computed(() => (typeof route.query.email === 'string' ? route.query.email : ''))
const password = ref('')
const passwordConfirmation = ref('')
const errors = ref<{ token?: string; password?: string }>({})
const isSubmitting = ref(false)
const needsCode = ref(false)

const enter = () => router.replace({ name: 'home' })

/** The link was used, but the new password is saved: it is asked on the login page. */
const goToLogin = () => router.replace({ name: 'login' })

async function submit(): Promise<void> {
    errors.value = {}

    if (password.value !== passwordConfirmation.value) {
        errors.value = { password: t('auth.choose_password.passwords_mismatch') }

        return
    }

    isSubmitting.value = true

    try {
        const response = await api.resetPassword({
            token: String(route.params.token),
            email: email.value,
            password: password.value,
            password_confirmation: passwordConfirmation.value,
            invitation: props.isInvitation,
        })

        if (response.twoFactor) {
            needsCode.value = true
        } else {
            session.set(response.data)
            await enter()
        }
    } catch (exception) {
        if (exception instanceof ApiError && exception.status === 422) {
            errors.value = { token: exception.errors.token?.[0], password: exception.errors.password?.[0] ?? exception.errors.email?.[0] }
        } else if (exception instanceof ApiError && exception.status === 429) {
            errors.value = { token: t('common.errors.too_many_attempts') }
        } else {
            errors.value = { token: t('auth.choose_password.failed') }
            throw exception
        }
    } finally {
        isSubmitting.value = false
    }
}
</script>

<template>
    <main class="login">
        <TwoFactorForm v-if="needsCode" @logged-in="enter" @expired="goToLogin" @back="goToLogin" />
        <form v-else class="login-card" @submit.prevent="submit">
            <div class="brand" role="img" aria-label="AdminPHP">
                <BrandLogo />
            </div>

            <h1>{{ isInvitation ? t('auth.choose_password.title_invitation') : t('auth.choose_password.title_reset') }}</h1>
            <p class="login-lead">
                {{ isInvitation ? t('auth.choose_password.lead_invitation') : t('auth.choose_password.lead_reset') }}
                <template v-if="!isInvitation && config.mcp">{{ t('auth.choose_password.revokes_tokens') }}</template>
            </p>

            <label class="login-field">
                <span>{{ t('common.fields.email') }}</span>
                <input :value="email" type="email" autocomplete="username" readonly />
            </label>

            <label class="login-field">
                <span>{{ t('auth.password') }}</span>
                <input v-model="password" type="password" autocomplete="new-password" minlength="8" required autofocus />
                <small class="text-xs font-normal text-faint">{{ t('auth.choose_password.password_hint') }}</small>
            </label>

            <label class="login-field">
                <span>{{ t('auth.choose_password.confirm_password') }}</span>
                <input v-model="passwordConfirmation" type="password" autocomplete="new-password" minlength="8" required />
            </label>

            <p v-if="errors.password" class="field-error" role="alert">{{ errors.password }}</p>

            <p v-if="errors.token" class="field-error" role="alert">
                {{ errors.token }}
                <RouterLink v-if="!isInvitation" :to="{ name: 'password.forgot', query: { email } }" class="font-medium text-ink underline decoration-ring-hover underline-offset-3">{{ t('auth.choose_password.new_link') }}</RouterLink>
                <template v-else>{{ t('auth.choose_password.ask_new_invitation') }}</template>
            </p>

            <UiButton type="submit" variant="primary" size="lg" :disabled="isSubmitting">
                {{ isSubmitting ? t('common.actions.saving') : isInvitation ? t('auth.choose_password.submit_invitation') : t('auth.choose_password.submit_reset') }}
            </UiButton>
        </form>
    </main>
</template>
