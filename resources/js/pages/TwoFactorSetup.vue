<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router'
import TwoFactorCard from '../components/account/TwoFactorCard.vue'
import BrandLogo from '../components/BrandLogo.vue'
import { t } from '../i18n'
import { useSessionStore } from '../stores/session'

/**
 * The only page within reach of a user who must turn on two-factor authentication.
 */
const session = useSessionStore()
const route = useRoute()
const router = useRouter()

async function enter(): Promise<void> {
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') ? route.query.redirect : '/'
    await router.replace(redirect)
}

async function logout(): Promise<void> {
    await session.logout()
    await router.replace({ name: 'login' })
}
</script>

<template>
    <main class="mx-auto flex min-h-screen w-full max-w-[680px] flex-col justify-center gap-6 px-4 py-10">
        <div class="flex items-center justify-between gap-4">
            <div class="brand" role="img" aria-label="AdminPHP">
                <BrandLogo />
            </div>
            <button type="button" class="link-button text-muted" @click="logout">{{ t('common.nav.logout') }}</button>
        </div>

        <div class="flex flex-col gap-1.5">
            <h1 class="text-2xl font-semibold tracking-tight text-strong">{{ t('auth.two_factor.required_title') }}</h1>
            <p class="text-muted">{{ t('auth.two_factor.required_lead') }}</p>
        </div>

        <TwoFactorCard is-required @done="enter" />
    </main>
</template>
