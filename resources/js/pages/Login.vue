<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ApiError } from '../api'
import BrandLogo from '../components/BrandLogo.vue'
import TwoFactorForm from '../components/TwoFactorForm.vue'
import { t } from '../i18n'
import { useSessionStore } from '../stores/session'
import UiButton from '../components/ui/UiButton.vue'

const session = useSessionStore()
const router = useRouter()
const route = useRoute()

const email = ref('')
const password = ref('')
const remember = ref(false)
const error = ref<string | null>(null)
const isSubmitting = ref(false)
const needsCode = ref(false)

async function enter(): Promise<void> {
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') ? route.query.redirect : '/'
    await router.replace(redirect)
}

/** Back to the password, with the reason when there is one. */
function askForPassword(message: string | null = null): void {
    needsCode.value = false
    password.value = ''
    error.value = message
}

async function submit(): Promise<void> {
    isSubmitting.value = true
    error.value = null

    try {
        if (await session.login(email.value, password.value, remember.value)) {
            await enter()
        } else {
            needsCode.value = true
        }
    } catch (exception) {
        if (exception instanceof ApiError && (exception.status === 422 || exception.status === 429)) {
            error.value = exception.errors.email?.[0] ?? exception.message
            password.value = ''
        } else {
            error.value = t('auth.login.failed')
            throw exception
        }
    } finally {
        isSubmitting.value = false
    }
}
</script>

<template>
    <main class="login">
        <TwoFactorForm v-if="needsCode" @logged-in="enter" @expired="askForPassword" @back="askForPassword()" />
        <form v-else class="login-card" @submit.prevent="submit">
            <div class="brand" role="img" aria-label="AdminPHP">
                <BrandLogo />
            </div>

            <h1>{{ t('auth.login.title') }}</h1>
            <p class="login-lead">{{ t('auth.login.lead') }}</p>

            <label class="login-field">
                <span>{{ t('common.fields.email') }}</span>
                <input v-model="email" type="email" autocomplete="username" required autofocus />
            </label>

            <label class="login-field">
                <span>{{ t('auth.password') }}</span>
                <input v-model="password" type="password" autocomplete="current-password" required />
            </label>

            <div class="flex items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-muted">
                    <input v-model="remember" type="checkbox" />
                    {{ t('auth.login.remember') }}
                </label>
                <RouterLink :to="{ name: 'password.forgot', query: email ? { email } : {} }" class="font-medium text-ink underline decoration-ring-hover underline-offset-3">{{ t('auth.login.forgot_link') }}</RouterLink>
            </div>

            <p v-if="error" class="field-error" role="alert">{{ error }}</p>

            <UiButton type="submit" variant="primary" size="lg" :disabled="isSubmitting">
                {{ isSubmitting ? t('auth.login.submitting') : t('auth.login.submit') }}
            </UiButton>
        </form>
    </main>
</template>
