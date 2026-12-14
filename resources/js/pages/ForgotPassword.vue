<script setup lang="ts">
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, ApiError } from '../api'
import BrandLogo from '../components/BrandLogo.vue'
import { t } from '../i18n'
import UiButton from '../components/ui/UiButton.vue'

const route = useRoute()

const email = ref(typeof route.query.email === 'string' ? route.query.email : '')
const sentMessage = ref<string | null>(null)
const error = ref<string | null>(null)
const isSubmitting = ref(false)

async function submit(): Promise<void> {
    isSubmitting.value = true
    error.value = null

    try {
        sentMessage.value = await api.forgotPassword(email.value)
    } catch (exception) {
        if (exception instanceof ApiError && (exception.status === 422 || exception.status === 429)) {
            error.value = exception.status === 429 ? t('auth.forgot.too_many_requests') : (exception.errors.email?.[0] ?? exception.message)
        } else {
            error.value = t('auth.forgot.failed')
            throw exception
        }
    } finally {
        isSubmitting.value = false
    }
}
</script>

<template>
    <main class="login">
        <form class="login-card" @submit.prevent="submit">
            <div class="brand" role="img" aria-label="AdminPHP">
                <BrandLogo />
            </div>

            <h1>{{ t('auth.forgot.title') }}</h1>

            <template v-if="sentMessage">
                <p class="login-lead" role="status">{{ sentMessage }} {{ t('auth.forgot.check_spam') }}</p>
            </template>

            <template v-else>
                <p class="login-lead">{{ t('auth.forgot.lead') }}</p>

                <label class="login-field">
                    <span>{{ t('common.fields.email') }}</span>
                    <input v-model="email" type="email" autocomplete="username" required autofocus />
                </label>

                <p v-if="error" class="field-error" role="alert">{{ error }}</p>

                <UiButton type="submit" variant="primary" size="lg" :disabled="isSubmitting">
                    {{ isSubmitting ? t('common.actions.sending') : t('auth.forgot.submit') }}
                </UiButton>
            </template>

            <RouterLink :to="{ name: 'login' }" class="self-center text-sm font-medium text-muted underline decoration-ring-hover underline-offset-3">{{ t('auth.forgot.back_to_login') }}</RouterLink>
        </form>
    </main>
</template>
