<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'
import { api, ApiError } from '../../api'
import { useToast } from '../../composables/useToast'
import { config } from '../../config'
import { t, tc } from '../../i18n'
import { useSessionStore } from '../../stores/session'
import type { TwoFactorSetup, ValidationErrors } from '../../types'
import UiBadge from '../ui/UiBadge.vue'
import UiButton from '../ui/UiButton.vue'
import UiCard from '../ui/UiCard.vue'
import UiField from '../ui/UiField.vue'
import UiIcon from '../ui/UiIcon.vue'
import UiInput from '../ui/UiInput.vue'

/**
 * Turns two-factor authentication on (password, QR code, first code, recovery codes), then
 * renews its recovery codes, moves it to another phone or turns it off. The secret and the recovery codes are shown once:
 * they only live in this component.
 */
const props = defineProps<{
    /** Alone on its page, for a user who must turn it on: it starts at once and cannot be cancelled. */
    isRequired?: boolean
}>()

const emit = defineEmits<{ done: []; tokensRevoked: [] }>()

const session = useSessionStore()
const toast = useToast()

/** The form shown under the state of the card, if any. */
const step = ref<'password' | 'confirm' | 'renew' | 'disable' | null>(props.isRequired ? 'password' : null)
const setup = ref<TwoFactorSetup | null>(null)
const recoveryCodes = ref<string[]>([])
const recoveryCodesLeft = ref<number | null>(null)
const password = ref('')
const code = ref('')
const revokeTokens = ref(false)
const errors = ref<ValidationErrors>({})
const isBusy = ref(false)
const body = ref<HTMLElement | null>(null)

// The autofocus attribute is ignored on a field added once the page is loaded.
watch(step, async () => {
    await nextTick()
    focusFirstField()
})

function focusFirstField(): void {
    body.value?.querySelector<HTMLInputElement>('form input:not([hidden])')?.focus()
}

onMounted(async () => {
    focusFirstField()

    if (session.user?.hasTwoFactor) {
        recoveryCodesLeft.value = (await api.twoFactor()).recoveryCodesLeft
    }
})

function open(next: typeof step.value): void {
    step.value = next
    password.value = ''
    code.value = ''
    revokeTokens.value = false
    errors.value = {}

    if (next !== 'confirm') {
        setup.value = null
    }
}

async function run(call: () => Promise<void>): Promise<void> {
    isBusy.value = true
    errors.value = {}

    try {
        await call()
    } catch (exception) {
        if (!(exception instanceof ApiError)) {
            throw exception
        }

        if (exception.errors.expired) {
            open('password')
            errors.value = { form: exception.errors.expired }
        } else if (exception.status === 422 || (exception.status === 429 && exception.errors.code)) {
            errors.value = exception.errors
        } else if (exception.status === 429) {
            errors.value = { form: [t('common.errors.too_many_attempts')] }
        } else {
            errors.value = { form: [exception.status === 409 ? exception.message : t('common.errors.unexpected')] }
        }

        code.value = ''
    } finally {
        isBusy.value = false
    }
}

const start = (): Promise<void> =>
    run(async () => {
        setup.value = await api.setUpTwoFactor(password.value, session.user?.hasTwoFactor ? code.value : undefined)
        open('confirm')
    })

const confirm = (): Promise<void> =>
    run(async () => {
        const isReplacing = session.user?.hasTwoFactor === true
        const confirmed = await api.confirmTwoFactor(code.value, revokeTokens.value)
        session.set(confirmed.user)

        if (revokeTokens.value) {
            emit('tokensRevoked')
        }

        showRecoveryCodes(confirmed.recoveryCodes)
        toast.success(t(isReplacing ? 'account.two_factor.replaced' : 'account.two_factor.enabled'))
    })

const renew = (): Promise<void> => run(async () => showRecoveryCodes(await api.renewRecoveryCodes(code.value)))

const disable = (): Promise<void> =>
    run(async () => {
        session.set(await api.disableTwoFactor(password.value, code.value))
        recoveryCodes.value = []
        open(null)
        toast.success(t('account.two_factor.disabled'))
    })

function dismissRecoveryCodes(): void {
    recoveryCodes.value = []
    emit('done')
}

function showRecoveryCodes(codes: string[]): void {
    recoveryCodes.value = codes
    recoveryCodesLeft.value = codes.length
    open(null)
}

async function copyRecoveryCodes(): Promise<void> {
    try {
        await navigator.clipboard.writeText(recoveryCodes.value.join('\n'))
        toast.success(t('account.two_factor.recovery.copied'))
    } catch {
        // No clipboard on a page served without HTTPS: the codes can still be selected.
        toast.error(t('account.tokens.copy_failed'))
    }
}

function downloadRecoveryCodes(): void {
    const link = document.createElement('a')
    link.href = URL.createObjectURL(new Blob([`${location.host}\n\n${recoveryCodes.value.join('\n')}\n`], { type: 'text/plain' }))
    link.download = `${t('account.two_factor.recovery.file_name')}-${location.hostname}.txt`
    link.click()
    URL.revokeObjectURL(link.href)
}
</script>

<template>
    <UiCard :title="t('account.two_factor.title')" :description="t('account.two_factor.description')">
        <div ref="body" class="flex flex-col gap-5">
            <div class="flex flex-wrap items-center gap-3">
                <UiBadge :tone="session.user?.hasTwoFactor ? 'success' : 'neutral'" dot>{{ t(session.user?.hasTwoFactor ? 'account.two_factor.on' : 'account.two_factor.off') }}</UiBadge>
                <small v-if="session.user?.hasTwoFactor && recoveryCodesLeft !== null" class="text-xs" :class="recoveryCodesLeft < 3 ? 'text-warning' : 'text-muted'">
                    {{ tc('account.two_factor.recovery.left', recoveryCodesLeft) }}
                </small>
            </div>

            <div v-if="recoveryCodes.length" class="flex flex-col gap-3 rounded-md border border-ring-control bg-sunken p-4" role="status">
                <div class="flex flex-col gap-0.5">
                    <b class="font-semibold text-strong">{{ t('account.two_factor.recovery.title') }}</b>
                    <p class="text-sm text-muted">{{ t('account.two_factor.recovery.hint') }}</p>
                </div>
                <ul class="grid w-fit grid-cols-2 gap-x-8 gap-y-1.5 rounded-md border border-ring-control bg-surface p-3 font-mono text-sm text-ink select-text">
                    <li v-for="recoveryCode in recoveryCodes" :key="recoveryCode">{{ recoveryCode }}</li>
                </ul>
                <div class="flex flex-wrap gap-2">
                    <UiButton variant="primary" @click="copyRecoveryCodes"><UiIcon name="copy" :size="14" /> {{ t('common.actions.copy') }}</UiButton>
                    <UiButton @click="downloadRecoveryCodes">{{ t('account.two_factor.recovery.download') }}</UiButton>
                    <UiButton @click="dismissRecoveryCodes">{{ t('account.two_factor.recovery.done') }}</UiButton>
                </div>
            </div>

            <form v-if="step === 'password'" class="flex max-w-[420px] flex-col gap-4" @submit.prevent="start">
                <p v-if="session.user?.hasTwoFactor" class="text-sm text-ink">{{ t('account.two_factor.replace_lead') }}</p>
                <input :value="session.user?.email" type="email" autocomplete="username" hidden />
                <UiField :label="t('account.password.current')" :error="errors.current_password?.[0]">
                    <UiInput v-model="password" type="password" autocomplete="current-password" required />
                </UiField>
                <UiField v-if="session.user?.hasTwoFactor" :label="t('auth.two_factor.code')" :hint="t('auth.two_factor.code_hint')" :error="errors.code?.[0]">
                    <UiInput v-model="code" type="text" autocomplete="one-time-code" autocapitalize="characters" required />
                </UiField>
                <p v-if="errors.form" class="field-error" role="alert">{{ errors.form[0] }}</p>
                <div class="flex gap-2">
                    <UiButton type="submit" variant="primary" :disabled="isBusy">{{ t('account.two_factor.continue') }}</UiButton>
                    <UiButton v-if="!isRequired" @click="open(null)">{{ t('common.actions.cancel') }}</UiButton>
                </div>
            </form>

            <form v-else-if="step === 'confirm' && setup" class="flex flex-col gap-4" @submit.prevent="confirm">
                <p class="text-sm text-ink">{{ t('account.two_factor.scan') }}</p>
                <div class="flex items-start gap-5 max-sm:flex-col">
                    <img :src="setup.qrCode" :alt="t('account.two_factor.qr_code')" width="180" height="180" class="flex-none rounded-md border border-ring-control bg-white" />
                    <div class="flex min-w-0 flex-col gap-2 text-sm text-muted">
                        <p>{{ t('account.two_factor.secret_hint') }}</p>
                        <code class="font-mono text-sm break-all text-ink select-all">{{ setup.secret.match(/.{1,4}/g)?.join(' ') }}</code>
                        <a :href="setup.uri" class="font-medium text-ink underline decoration-ring-hover underline-offset-3 sm:hidden">{{ t('account.two_factor.open_app') }}</a>
                    </div>
                </div>
                <UiField class="max-w-[420px]" :label="t('account.two_factor.first_code')" :error="errors.code?.[0]">
                    <UiInput v-model="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required />
                </UiField>
                <label v-if="config.mcp" class="flex items-start gap-2.5">
                    <input v-model="revokeTokens" type="checkbox" class="mt-0.5 flex-none" />
                    <span class="flex flex-col gap-0.5">
                        <span class="text-sm font-medium text-ink">{{ t('account.two_factor.revoke_tokens') }}</span>
                        <small class="text-xs text-faint">{{ t('account.two_factor.revoke_tokens_hint') }}</small>
                    </span>
                </label>
                <p v-if="errors.form" class="field-error" role="alert">{{ errors.form[0] }}</p>
                <div class="flex gap-2">
                    <UiButton type="submit" variant="primary" :disabled="isBusy">{{ t(session.user?.hasTwoFactor ? 'account.two_factor.replace_confirm' : 'account.two_factor.enable') }}</UiButton>
                    <UiButton @click="open(isRequired ? 'password' : null)">{{ t('common.actions.cancel') }}</UiButton>
                </div>
            </form>

            <form v-else-if="step === 'renew' || step === 'disable'" class="flex max-w-[420px] flex-col gap-4" @submit.prevent="step === 'renew' ? renew() : disable()">
                <p class="text-sm text-ink">{{ t(step === 'renew' ? 'account.two_factor.renew_lead' : 'account.two_factor.disable_lead') }}</p>
                <template v-if="step === 'disable'">
                    <input :value="session.user?.email" type="email" autocomplete="username" hidden />
                    <UiField :label="t('account.password.current')" :error="errors.current_password?.[0]">
                        <UiInput v-model="password" type="password" autocomplete="current-password" required />
                    </UiField>
                </template>
                <UiField :label="t('auth.two_factor.code')" :hint="t('auth.two_factor.code_hint')" :error="errors.code?.[0]">
                    <UiInput v-model="code" type="text" autocomplete="one-time-code" autocapitalize="characters" required />
                </UiField>
                <p v-if="errors.form" class="field-error" role="alert">{{ errors.form[0] }}</p>
                <div class="flex gap-2">
                    <UiButton type="submit" :variant="step === 'renew' ? 'primary' : 'danger'" :disabled="isBusy">{{ t(step === 'renew' ? 'account.two_factor.renew' : 'account.two_factor.disable') }}</UiButton>
                    <UiButton @click="open(null)">{{ t('common.actions.cancel') }}</UiButton>
                </div>
            </form>

            <div v-else-if="session.user?.hasTwoFactor && !isRequired" class="flex flex-wrap items-center gap-2">
                <UiButton @click="open('renew')">{{ t('account.two_factor.renew') }}</UiButton>
                <UiButton @click="open('password')">{{ t('account.two_factor.replace') }}</UiButton>
                <small v-if="session.user.requiresTwoFactor" class="text-xs text-muted">{{ t('account.two_factor.required') }}</small>
                <UiButton v-else variant="danger" @click="open('disable')">{{ t('account.two_factor.disable') }}</UiButton>
            </div>
            <div v-else-if="!isRequired" class="flex">
                <UiButton variant="primary" @click="open('password')">{{ t('account.two_factor.enable') }}</UiButton>
            </div>
        </div>
    </UiCard>
</template>
