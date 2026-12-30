<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api, ApiError } from '../../api'
import { useToast } from '../../composables/useToast'
import { formatDate, formatRelative } from '../../format'
import { t, tc } from '../../i18n'
import { useSessionStore } from '../../stores/session'
import type { AccessToken, McpConfig, ValidationErrors } from '../../types'
import UiBadge from '../ui/UiBadge.vue'
import UiButton from '../ui/UiButton.vue'
import UiCard from '../ui/UiCard.vue'
import UiField from '../ui/UiField.vue'
import UiIcon from '../ui/UiIcon.vue'
import UiInput from '../ui/UiInput.vue'
import { controlClasses } from '../ui/controlClasses'
import { assistants, type Assistant } from './assistants'

/**
 * The access keys the user gives to AI clients to reach the MCP server with their account.
 * A new key is shown once: it only lives in this component, until the user is done with it.
 */
const props = defineProps<{ mcp: McpConfig }>()

const session = useSessionStore()
const toast = useToast()

const tokens = ref<AccessToken[]>([])
const isLoading = ref(true)
const hasLoadFailed = ref(false)
const assistant = ref<Assistant>(assistants[0])
const name = ref(assistant.value.label)
const days = ref(props.mcp.defaultTokenLifetime)
const canWrite = ref(false)
const code = ref('')
const errors = ref<ValidationErrors>({})
const isCreating = ref(false)
const revokingId = ref<string | null>(null)
const plainTextToken = ref<string | null>(null)
const createdId = ref<string | null>(null)
const copied = ref<string | null>(null)

/** Named after the site, so the keys of several sites live side by side in the same client. */
const serverName = new URL(props.mcp.url).hostname.replace(/[^a-z0-9]+/gi, '-')

const snippet = computed(() => assistant.value.snippet(serverName, props.mcp.url, plainTextToken.value ?? ''))

const assistantButtonClass = [
    'flex h-full items-center rounded-sm border border-transparent px-3 max-sm:flex-1 max-sm:justify-center max-sm:px-1',
    'text-sm font-medium text-muted transition-[background,color]',
    'hover:not-aria-pressed:text-ink aria-pressed:border-ring-control aria-pressed:bg-surface aria-pressed:text-strong',
]

/** The key is named after its assistant, unless the user typed a name. */
function choose(option: Assistant): void {
    if (name.value.trim() === '' || name.value === assistant.value.label) {
        name.value = option.label
    }

    assistant.value = option
}

onMounted(async () => {
    try {
        tokens.value = await api.accessTokens()
    } catch (exception) {
        hasLoadFailed.value = true
        console.error(exception)
    } finally {
        isLoading.value = false
    }
})

async function create(): Promise<void> {
    isCreating.value = true
    errors.value = {}

    try {
        const created = await api.createAccessToken({ name: name.value, days: days.value, canWrite: canWrite.value, ...(session.user?.hasTwoFactor ? { code: code.value } : {}) })

        tokens.value = [created.accessToken, ...tokens.value]
        plainTextToken.value = created.plainTextToken
        createdId.value = created.accessToken.id
        canWrite.value = false
    } catch (exception) {
        if (exception instanceof ApiError && exception.status === 422) {
            errors.value = exception.errors
        } else if (exception instanceof ApiError && exception.status === 429) {
            errors.value = exception.errors.code ? exception.errors : { form: [t('common.errors.too_many_attempts')] }
        } else {
            errors.value = { form: [t('common.errors.unexpected')] }
            console.error(exception)
        }
    } finally {
        code.value = ''
        isCreating.value = false
    }
}

async function revoke(token: AccessToken): Promise<void> {
    if (!window.confirm(t('account.tokens.confirm_revoke', { name: token.name }))) {
        return
    }

    revokingId.value = token.id

    try {
        await api.revokeAccessToken(token.id)
        tokens.value = tokens.value.filter((existing) => existing.id !== token.id)

        if (token.id === createdId.value) {
            plainTextToken.value = null
        }

        toast.success(t('account.tokens.revoked'))
    } catch (exception) {
        toast.error(t('common.errors.unexpected'))
        console.error(exception)
    } finally {
        revokingId.value = null
    }
}

async function copy(text: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text)
        copied.value = text
        setTimeout(() => (copied.value = null), 1500)
    } catch {
        // No clipboard on a page served without HTTPS: the text can still be selected.
        toast.error(t('account.tokens.copy_failed'))
    }
}
</script>

<template>
    <UiCard :title="t('account.tokens.title')" :description="t('account.tokens.description')">
        <div class="flex flex-col gap-5">
            <UiField :label="t('account.tokens.server_url')" :hint="t('account.tokens.server_url_hint')">
                <span class="flex gap-2">
                    <UiInput :model-value="mcp.url" type="text" readonly />
                    <UiButton class="flex-none" @click="copy(mcp.url)">
                        <UiIcon :name="copied === mcp.url ? 'check' : 'copy'" :size="14" /> {{ copied === mcp.url ? t('account.tokens.copied') : t('common.actions.copy') }}
                    </UiButton>
                </span>
            </UiField>

            <p v-if="isLoading" class="text-muted">{{ t('common.loading') }}</p>
            <p v-else-if="hasLoadFailed" class="field-error" role="alert">{{ t('common.errors.unexpected') }}</p>
            <p v-else-if="tokens.length === 0" class="text-muted">{{ t('account.tokens.empty') }}</p>
            <ul v-else class="divide-y divide-line border-y border-y-line">
                <li v-for="token in tokens" :key="token.id" class="flex items-center gap-3 py-3">
                    <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span class="flex flex-wrap items-center gap-2">
                            <b class="min-w-0 truncate font-semibold text-strong">{{ token.name }}</b>
                            <UiBadge v-if="token.isExpired" tone="danger">{{ t('account.tokens.expired') }}</UiBadge>
                            <UiBadge v-else :tone="token.canWrite ? 'warning' : 'neutral'">{{ t(token.canWrite ? 'account.tokens.read_write' : 'account.tokens.read_only') }}</UiBadge>
                        </span>
                        <small class="text-xs text-muted">
                            <template v-if="token.expiresAt">{{ t(token.isExpired ? 'account.tokens.expired_on' : 'account.tokens.expires_on', { date: formatDate(token.expiresAt) }) }} · </template>
                            {{ token.lastUsedAt ? t('account.tokens.last_used', { date: formatRelative(token.lastUsedAt) }) : t('account.tokens.never_used') }}
                        </small>
                    </div>
                    <UiButton variant="danger" :disabled="revokingId !== null" :aria-label="t('account.tokens.revoke_label', { name: token.name })" @click="revoke(token)">
                        {{ t('account.tokens.revoke') }}
                    </UiButton>
                </li>
            </ul>

            <div class="flex flex-col gap-1.5">
                <span id="assistant-label" class="text-sm font-medium text-ink">{{ t('account.tokens.assistant') }}</span>
                <div class="flex h-8.5 w-fit gap-0.5 rounded-md bg-accent-soft p-[3px] max-sm:w-full" role="group" aria-labelledby="assistant-label">
                    <button v-for="option in assistants" :key="option.name" type="button" :class="assistantButtonClass" :aria-pressed="assistant.name === option.name" @click="choose(option)">
                        {{ option.label }}
                    </button>
                </div>
                <small class="text-xs text-faint">{{ t(`account.tokens.assistants.${assistant.name}.works_with`) }}</small>
            </div>

            <div v-if="plainTextToken" class="flex flex-col gap-3 rounded-md border border-ring-control bg-sunken p-4" role="status">
                <div class="flex flex-col gap-0.5">
                    <b class="font-semibold text-strong">{{ t('account.tokens.created') }}</b>
                    <p class="text-sm text-muted">{{ t('account.tokens.created_hint') }}</p>
                </div>
                <p class="text-sm text-ink">{{ t(`account.tokens.assistants.${assistant.name}.program`) }}</p>
                <pre class="rounded-md border border-ring-control bg-surface p-3 font-mono text-xs break-all whitespace-pre-wrap text-ink select-all">{{ snippet }}</pre>
                <p class="text-sm text-ink">{{ t(`account.tokens.assistants.${assistant.name}.online`) }}</p>
                <div class="flex flex-wrap gap-2">
                    <UiButton variant="primary" @click="copy(snippet)">
                        <UiIcon :name="copied === snippet ? 'check' : 'copy'" :size="14" /> {{ copied === snippet ? t('account.tokens.copied') : t('account.tokens.copy_snippet') }}
                    </UiButton>
                    <UiButton @click="copy(plainTextToken)">
                        <UiIcon :name="copied === plainTextToken ? 'check' : 'copy'" :size="14" /> {{ copied === plainTextToken ? t('account.tokens.copied') : t('account.tokens.copy_token') }}
                    </UiButton>
                    <UiButton @click="plainTextToken = null">{{ t('account.tokens.done') }}</UiButton>
                </div>
            </div>

            <form v-else class="flex max-w-[420px] flex-col gap-4" @submit.prevent="create">
                <UiField :label="t('account.tokens.name')" :hint="t('account.tokens.name_hint')" :error="errors.name?.[0]">
                    <UiInput v-model="name" type="text" autocomplete="off" required maxlength="60" />
                </UiField>

                <UiField :label="t('account.tokens.lifetime')" :error="errors.days?.[0]">
                    <select v-model="days" :class="[controlClasses, 'w-full']">
                        <option v-for="lifetime in mcp.tokenLifetimes" :key="lifetime" :value="lifetime">{{ tc('account.tokens.days', lifetime) }}</option>
                    </select>
                </UiField>

                <label class="flex items-start gap-2.5">
                    <input v-model="canWrite" type="checkbox" class="mt-0.5 flex-none" />
                    <span class="flex flex-col gap-0.5">
                        <span class="text-sm font-medium text-ink">{{ t('account.tokens.can_write') }}</span>
                        <small class="text-xs text-faint">{{ t('account.tokens.can_write_hint') }}</small>
                    </span>
                </label>

                <UiField v-if="session.user?.hasTwoFactor" :label="t('auth.two_factor.code')" :hint="t('account.tokens.code_hint')" :error="errors.code?.[0]">
                    <UiInput v-model="code" type="text" autocomplete="one-time-code" autocapitalize="characters" required />
                </UiField>

                <p v-if="errors.form" class="field-error" role="alert">{{ errors.form[0] }}</p>

                <div class="flex gap-2">
                    <UiButton type="submit" variant="primary" :disabled="isCreating">{{ isCreating ? t('account.tokens.creating') : t('account.tokens.create') }}</UiButton>
                </div>
            </form>
        </div>
    </UiCard>
</template>
