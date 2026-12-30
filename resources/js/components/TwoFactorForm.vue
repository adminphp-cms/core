<script setup lang="ts">
import type { VNode } from 'vue'
import { useTwoFactorCode } from '../composables/useTwoFactorCode'
import { t } from '../i18n'
import BrandLogo from './BrandLogo.vue'
import UiButton from './ui/UiButton.vue'

/**
 * The card asking for the code of the two-factor authentication, on the pages where one logs in.
 */
const emit = defineEmits<{ loggedIn: []; expired: [message: string]; back: [] }>()

const { code, error, isSubmitting, submit } = useTwoFactorCode(
    () => emit('loggedIn'),
    (message) => emit('expired', message),
)

const focusField = (field: VNode): void => (field.el as HTMLInputElement | null)?.focus()
</script>

<template>
    <form class="login-card" @submit.prevent="submit">
        <div class="brand" role="img" aria-label="AdminPHP">
            <BrandLogo />
        </div>

        <h1>{{ t('auth.two_factor.title') }}</h1>
        <p class="login-lead">{{ t('auth.two_factor.lead') }}</p>

        <label class="login-field">
            <span>{{ t('auth.two_factor.code') }}</span>
            <input v-model="code" type="text" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" required @vue:mounted="focusField" />
            <small class="text-xs font-normal text-faint">{{ t('auth.two_factor.code_hint') }}</small>
        </label>

        <p v-if="error" class="field-error" role="alert">{{ error }}</p>

        <UiButton type="submit" variant="primary" size="lg" :disabled="isSubmitting">
            {{ isSubmitting ? t('auth.login.submitting') : t('auth.login.submit') }}
        </UiButton>

        <button type="button" class="link-button self-center text-muted" @click="emit('back')">{{ t('auth.two_factor.back') }}</button>
    </form>
</template>
