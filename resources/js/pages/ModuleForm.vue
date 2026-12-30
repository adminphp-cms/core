<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, ApiError } from '../api'
import { isFilled } from '../composables/useLocalizedValue'
import { config } from '../config'
import PreviewPanel from '../components/PreviewPanel.vue'
import PublicationPanel from '../components/PublicationPanel.vue'
import { provideFormContext } from '../composables/useFormContext'
import { useMediaQuery } from '../composables/useMediaQuery'
import { useToast } from '../composables/useToast'
import { useAutosave } from '../composables/useAutosave'
import { useEditLock } from '../composables/useEditLock'
import { useSaveShortcut, useUnsavedChanges } from '../composables/useUnsavedChanges'
import UiButton from '../components/ui/UiButton.vue'
import UiIconButton from '../components/ui/UiIconButton.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import { leaveWithArrows } from '../fields/caret'
import FieldRenderer from '../fields/FieldRenderer.vue'
import { keepNewerEdits, snapshot } from '../fields/keepNewerEdits'
import { isFieldVisible } from '../fields/visibility'
import { initialValue } from '../fields/initialValues'
import { formatDuration } from '../format'
import { t } from '../i18n'
import { useEditorStore } from '../stores/editor'
import { useModulesStore } from '../stores/modules'
import type { BlockValue, FieldSchema, FormValues, Item, ModuleSchema, Publication, RevisionSummary } from '../types'

const props = defineProps<{ module: string; id?: string }>()

const router = useRouter()
const modulesStore = useModulesStore()
const editor = useEditorStore()

const schema = ref<ModuleSchema | null>(null)
const values = ref<FormValues>({})
const itemTitle = ref('')
const isDirty = ref(false)
const isSaving = ref(false)
const isAutosaving = ref(false)
/** The last automatic save was refused: a field is not valid yet. */
const isAutosaveInvalid = ref(false)
/** The page is about to be left for another one: the form is frozen, as edits would be lost. */
const isLeaving = ref(false)
/** The editor only shows once the schema and the item are there, so nothing empty can be saved. */
const isLoaded = ref(false)

provideFormContext({ values, isNew: computed(() => !props.id) })
const toast = useToast()
const publication = ref<Publication | null>(null)
const revisions = ref<RevisionSummary[]>([])
const isPreviewOpen = ref(false)
const isPreviewFullScreen = ref(false)
/** Wide enough for the text and the page side by side. */
const isWide = useMediaQuery('(min-width: 1100px)')

const isPreviewBeside = computed(() => isPreviewOpen.value && isWide.value && !isPreviewFullScreen.value)
watch(isPreviewBeside, (isBeside) => (editor.isPreviewBeside = isBeside))

onBeforeUnmount(() => {
    editor.isPreviewBeside = false
})

/** Reloads the saved item, e.g. once the lock frees up after watching someone else edit it. */
async function reloadItem(): Promise<void> {
    if (props.id) {
        await applyItem(await api.item(props.module, props.id))
        await loadRevisions(props.id)
    }
}

const editLock = useEditLock(props.module, props.id, reloadItem)
const isReadOnly = editLock.isReadOnly

async function takeOverLock(): Promise<void> {
    const name = editLock.lock.value?.userName ?? t('form.lock.other_person')

    if (window.confirm(t('form.lock.take_over_confirm', { name }))) {
        await editLock.takeOver()
    }
}

function reloadPage(): void {
    isDirty.value = false
    window.location.reload()
}
const publishStartAt = ref('')
const publishEndAt = ref('')

const isPublishable = computed(() => schema.value?.publishable === true)

/** Fields of the content, and those shown in the side column (the address, say). */
const contentFields = computed(() => schema.value?.fields.filter((field) => !field.sidebar) ?? [])
/** The fields after the blocks are not part of the text: they show in a card under the page. */
const lastBlocksIndex = computed(() => contentFields.value.map((field) => field.type).lastIndexOf('blocks'))
const pageFields = computed(() => (lastBlocksIndex.value === -1 ? contentFields.value : contentFields.value.slice(0, lastBlocksIndex.value + 1)))
const detailFields = computed(() => (lastBlocksIndex.value === -1 ? [] : contentFields.value.slice(lastBlocksIndex.value + 1)))
const hasVisibleDetails = computed(() => detailFields.value.some((field) => isFieldVisible(field, values.value)))
/** Short fields go two by two. */
const isShortField = (field: FieldSchema): boolean => ['date', 'toggle', 'select'].includes(field.type) || (field.type === 'text' && !field.multiline)
const sidebarFields = computed(() => schema.value?.fields.filter((field) => field.sidebar) ?? [])
/** Blocks with fields marked `inSidebar()` show them in the side column while selected. */
const hasBlockSettings = computed(
    () => schema.value?.fields.some((field) => field.type === 'blocks' && field.blocks.some((block) => block.fields.some((blockField) => blockField.sidebar))) ?? false,
)
const hasSideColumn = computed(() => publication.value !== null || sidebarFields.value.length > 0 || hasBlockSettings.value)

const isScheduleChanged = computed(
    () =>
        publication.value !== null &&
        (publishStartAt.value !== toLocalInput(publication.value.publishStartAt) ||
            publishEndAt.value !== toLocalInput(publication.value.publishEndAt)),
)

/**
 * Whether publishing would change what the site shows.
 */
const hasSomethingToPublish = computed(
    () =>
        publication.value === null ||
        publication.value.status !== 'published' ||
        publication.value.hasDraft ||
        isDirty.value ||
        isScheduleChanged.value,
)

const saveStatus = computed(() => {
    if (!props.id) {
        return { label: t('form.status.not_saved'), isSaved: false }
    }

    if (isAutosaving.value) {
        return { label: t('form.status.saving'), isSaved: false }
    }

    if (isDirty.value) {
        return { label: isAutosaveInvalid.value ? t('form.status.to_correct') : t('form.status.unsaved_changes'), isSaved: false }
    }

    if (publication.value?.hasDraft) {
        return { label: t('form.status.saved_not_published'), isSaved: false }
    }

    return { label: t('form.status.saved'), isSaved: true }
})

const publishLabel = computed(() => {
    if (publication.value?.status === 'published') {
        return hasSomethingToPublish.value ? t('form.actions.publish_changes') : t('form.actions.published')
    }

    return t('form.actions.publish')
})

/**
 * ISO date from the API to the value of a datetime-local input, in the browser time zone.
 */
function toLocalInput(iso: string | null): string {
    if (iso === null) {
        return ''
    }

    const date = new Date(iso)
    date.setMinutes(date.getMinutes() - date.getTimezoneOffset())

    return date.toISOString().slice(0, 16)
}

function fromLocalInput(value: string): string | null {
    return value === '' ? null : new Date(value).toISOString()
}

/**
 * Whether a translatable value is filled in the default locale but not in the given one,
 * looking inside blocks too.
 */
function hasMissingTranslation(fields: FieldSchema[], fieldValues: Record<string, unknown>, locale: string): boolean {
    return fields.some((field) => {
        const value = fieldValues[field.name]

        if (!isFieldVisible(field, fieldValues)) {
            return false
        }

        if (field.type === 'blocks') {
            return ((value as BlockValue[] | undefined) ?? []).some((block) => {
                const blockSchema = field.blocks.find((candidate) => candidate.type === block.type)

                return blockSchema !== undefined && hasMissingTranslation(blockSchema.fields, block.content, locale)
            })
        }

        if (!field.translatable) {
            return false
        }

        const translations = (value ?? {}) as Record<string, unknown>

        return isFilled(translations[config.defaultLocale]) && !isFilled(translations[locale])
    })
}

const localesWithGaps = computed(() =>
    schema.value === null
        ? []
        : config.locales.filter((locale) => locale !== config.defaultLocale && hasMissingTranslation(schema.value!.fields, values.value, locale)),
)

/** What the form holds, publication window included. */
function currentForm() {
    return { values: snapshot(values.value), publishStartAt: publishStartAt.value, publishEndAt: publishEndAt.value }
}

/** Shows the saved item, keeping what was edited since the form was `sent`. */
async function applyItem(item: Item, sent = currentForm()): Promise<void> {
    const { values: newValues, hasNewerEdits } = keepNewerEdits(item.values, values.value, sent.values)

    values.value = newValues
    itemTitle.value = item.title
    publication.value = item.publication

    if (item.publication !== null) {
        if (publishStartAt.value === sent.publishStartAt) {
            publishStartAt.value = toLocalInput(item.publication.publishStartAt)
        }

        if (publishEndAt.value === sent.publishEndAt) {
            publishEndAt.value = toLocalInput(item.publication.publishEndAt)
        }
    }

    await nextTick()
    isDirty.value = hasNewerEdits
}

/**
 * Whether saving leaves the site as it is: a content that is offline, or whose changes wait in a
 * draft. The others are only saved when asked.
 */
const canAutosave = computed(() => props.id !== undefined && publication.value !== null && (publication.value.status !== 'published' || schema.value?.revisions === true))

/** The slugs made from the title by the server, in the languages where the form has none. */
function applyGeneratedSlugs(item: Item): void {
    for (const field of schema.value?.fields ?? []) {
        if (field.type !== 'slug') {
            continue
        }

        const saved = item.values[field.name]
        const current = values.value[field.name]

        if (!field.translatable) {
            values.value[field.name] = isFilled(current) ? current : saved
        } else {
            const filled = Object.entries((current ?? {}) as Record<string, unknown>).filter(([, slug]) => isFilled(slug))
            values.value[field.name] = { ...((saved ?? {}) as object), ...Object.fromEntries(filled) }
        }
    }
}

/**
 * Saves while the user writes. The form stays as it is, cursor included, and nothing is announced
 * but the status: an unfinished field is not an error yet.
 */
async function autosave(): Promise<boolean> {
    const sent = JSON.stringify(values.value)
    isAutosaving.value = true
    isAutosaveInvalid.value = false

    try {
        const item = await api.updateItem(props.module, props.id!, JSON.parse(sent), { isBackground: true })
        const isUnchanged = JSON.stringify(values.value) === sent

        itemTitle.value = item.title
        publication.value = item.publication
        applyGeneratedSlugs(item)
        await nextTick()
        isDirty.value = !isUnchanged

        return true
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            isAutosaveInvalid.value = true

            // Sent again once the form changes.
            return true
        }

        if (error instanceof ApiError && error.status === 423) {
            toast.error(error.message)
            await editLock.markLost()
        } else {
            console.error(error)
        }

        return false
    } finally {
        isAutosaving.value = false
    }
}

const { settle: settleAutosave } = useAutosave(
    values,
    () => isLoaded.value && isDirty.value && !isAutosaveInvalid.value && canAutosave.value && !isSaving.value && !isReadOnly.value,
    autosave,
)

async function loadRevisions(id: string): Promise<void> {
    revisions.value = schema.value?.revisions ? await api.revisions(props.module, id) : []
}

/**
 * Runs an API call that returns the item, with the shared busy state and error handling.
 */
async function run(action: () => Promise<Item>, successMessage: string): Promise<Item | null> {
    isSaving.value = true
    // A new item opens on its own page once saved: nothing can be typed until then.
    isLeaving.value = !props.id
    editor.errors = {}
    isAutosaveInvalid.value = false
    await settleAutosave()

    const sent = currentForm()

    try {
        const item = await action()
        await applyItem(item, sent)
        toast.success(successMessage)
        modulesStore.loadModules()

        return item
    } catch (error) {
        if (error instanceof ApiError && error.status === 423) {
            toast.error(error.message)
            await editLock.markLost()

            return null
        }

        if (error instanceof ApiError && error.status === 422) {
            editor.errors = error.errors
            toast.error(error.errors.publishEndAt?.[0] ?? t('form.errors.invalid'))

            return null
        }

        console.error(error)
        toast.error(t('form.errors.failed'))

        return null
    } finally {
        isSaving.value = false
        isLeaving.value = false
    }
}

async function goToItem(id: string): Promise<void> {
    if (!props.id) {
        await router.replace({ name: 'module.edit', params: { module: props.module, id } })
    }
}

async function save(): Promise<void> {
    const item = await run(
        () => (props.id ? api.updateItem(props.module, props.id, values.value) : api.createItem(props.module, values.value)),
        publication.value?.status === 'published' ? t('form.toasts.saved_not_published') : t('form.toasts.saved'),
    )

    if (item !== null) {
        await goToItem(item.id)
    }
}

useUnsavedChanges(isDirty)
useSaveShortcut(() => {
    if (isLoaded.value && !isSaving.value && !isReadOnly.value) {
        save()
    }
})

async function publish(): Promise<void> {
    const options = { publishStartAt: fromLocalInput(publishStartAt.value), publishEndAt: fromLocalInput(publishEndAt.value) }

    const item = await run(async () => {
        if (!props.id) {
            const created = await api.createItem(props.module, values.value)

            return api.publishItem(props.module, created.id, options)
        }

        return api.publishItem(props.module, props.id, { ...options, values: isDirty.value ? values.value : undefined })
    }, t('form.toasts.published'))

    if (item !== null) {
        await loadRevisions(item.id)
        await goToItem(item.id)
    }
}

async function unpublish(): Promise<void> {
    if (props.id && window.confirm(t('form.confirm.unpublish'))) {
        await run(() => api.unpublishItem(props.module, props.id!), t('form.toasts.unpublished'))
    }
}

async function discardDraft(): Promise<void> {
    if (props.id && window.confirm(t('form.confirm.discard_draft'))) {
        await run(() => api.discardDraft(props.module, props.id!), t('form.toasts.draft_discarded'))
    }
}

async function duplicate(): Promise<void> {
    if (!props.id || (isDirty.value && !window.confirm(t('form.confirm.duplicate')))) {
        return
    }

    isSaving.value = true
    isLeaving.value = true

    try {
        await settleAutosave()
        const copy = await api.duplicateItem(props.module, props.id)
        isDirty.value = false
        modulesStore.loadModules()
        await router.push({ name: 'module.edit', params: { module: props.module, id: copy.id } })
        toast.success(t('form.toasts.duplicated'))
    } catch (error) {
        console.error(error)
        toast.error(t('form.errors.duplicate_failed'))
    } finally {
        isSaving.value = false
        isLeaving.value = false
    }
}

async function trash(): Promise<void> {
    if (!props.id || !window.confirm(t('form.confirm.trash'))) {
        return
    }

    isSaving.value = true
    isLeaving.value = true

    try {
        await settleAutosave()
        await api.trashItem(props.module, props.id)
        isDirty.value = false
        modulesStore.loadModules()
        await router.push({ name: 'module.index', params: { module: props.module } })
        toast.success(t('form.toasts.trashed'))
    } catch (error) {
        console.error(error)
        toast.error(t('form.errors.trash_failed'))
    } finally {
        isSaving.value = false
        isLeaving.value = false
    }
}

async function restoreRevision(revisionId: string): Promise<void> {
    const message = isDirty.value
        ? t('form.confirm.restore_revision_unsaved')
        : t('form.confirm.restore_revision')

    if (props.id && window.confirm(message)) {
        await run(() => api.restoreRevision(props.module, props.id!, revisionId), t('form.toasts.revision_restored'))
    }
}

/** Utility sets of the editor layout, shared by the loading skeleton and the loaded editor. */
const canvasClass = 'px-7 pt-8 pb-16 max-md:px-3 max-md:pt-4 max-md:pb-8'
/** The margin is measured on the sheet, so an image can cross it to the edges. */
const sheetMarginClass = '[--sheet-margin:clamp(20px,10cqi,80px)] px-(--sheet-margin) max-md:[--sheet-margin:18px]'
const docClass = '@container relative z-1 mx-auto max-w-[800px] rounded-lg border border-ring-card bg-surface shadow-(--page-shadow)'
const docBodyClass = [sheetMarginClass, 'pt-14 pb-6 max-md:pt-6']
const skeletonClass =
    'block rounded-sm bg-[linear-gradient(90deg,var(--accent-soft)_0%,var(--hover)_50%,var(--accent-soft)_100%)] bg-[length:200%_100%] animate-[shimmer_1.4s_linear_infinite]'
const inspectorLayoutClass = 'grid grid-cols-[minmax(0,1fr)_320px] items-start max-xl:block'
const localeButtonClass = [
    'flex items-center gap-1.5 rounded-sm border border-transparent px-2.5',
    'text-xs font-semibold tracking-[0.03em] text-muted transition-[background,color]',
    'aria-pressed:border-ring-control aria-pressed:bg-surface aria-pressed:text-strong',
]

/** The "⋯" menu of the header, for the actions used now and then. */
const isMoreOpen = ref(false)
const moreMenuClass =
    'absolute top-[calc(100%+6px)] right-0 z-20 w-56 rounded-lg border border-ring-card bg-surface p-1 shadow-popover animate-[pop-in_150ms_var(--ease-snappy)]'
const moreItemClass =
    'flex h-8.5 w-full items-center gap-2 rounded-sm border-none px-2.5 text-left text-sm text-ink transition-[background] hover:not-disabled:bg-nav-hover disabled:opacity-50'

function runMoreAction(action: () => Promise<void>): void {
    isMoreOpen.value = false
    action()
}

function closeMoreMenu(event: Event): void {
    if (!(event.target as HTMLElement).closest('.more-actions')) {
        isMoreOpen.value = false
    }
}

function closeMoreMenuOnEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        isMoreOpen.value = false
    }
}

onMounted(() => {
    document.addEventListener('click', closeMoreMenu)
    document.addEventListener('keydown', closeMoreMenuOnEscape)
})
onBeforeUnmount(() => {
    document.removeEventListener('click', closeMoreMenu)
    document.removeEventListener('keydown', closeMoreMenuOnEscape)
})

/** What is saved by itself needs no button, unless a field was refused; ⌘/Ctrl+S and the menu still save. */
const isSaveShown = computed(() => !canAutosave.value || isAutosaveInvalid.value || schema.value?.singleton === true)

const saveStatusClass = computed(() => (saveStatus.value.isSaved ? 'text-muted before:bg-success' : 'text-warning before:bg-current'))

onMounted(async () => {
    editor.locale = config.defaultLocale
    editor.errors = {}

    schema.value = await modulesStore.schema(props.module)

    if (props.id) {
        await applyItem(await api.item(props.module, props.id))
        await loadRevisions(props.id)
    } else {
        values.value = Object.fromEntries(schema.value.fields.map((field) => [field.name, initialValue(field)]))
        itemTitle.value = t('form.new_item')
    }

    isLoaded.value = true
    watch(
        values,
        () => {
            isDirty.value = true
            isAutosaveInvalid.value = false
        },
        { deep: true },
    )
})
</script>

<template>
    <main class="page">
        <header class="top">
            <div class="crumbs">
                <strong v-if="schema?.singleton">{{ schema.title }}</strong>
                <template v-else>
                    <RouterLink :to="{ name: 'module.index', params: { module } }" class="max-md:inline-grid max-md:size-8 max-md:place-items-center" :aria-label="schema?.title">
                        <UiIcon name="chevron-left" :size="18" class="md:hidden" /><span class="max-md:hidden">{{ schema?.title }}</span>
                    </RouterLink>
                    <!-- On a phone the title right below says it already. -->
                    <span class="max-md:hidden"> / <strong>{{ itemTitle }}</strong></span>
                </template>
            </div>

            <div v-if="config.locales.length > 1" class="flex h-8 gap-0.5 rounded-md bg-accent-soft p-[3px]" role="group" :aria-label="t('form.input_locale')">
                <button
                    v-for="locale in config.locales"
                    :key="locale"
                    type="button"
                    :class="localeButtonClass"
                    :aria-pressed="editor.locale === locale"
                    @click="editor.locale = locale"
                >
                    {{ locale.toUpperCase() }}
                    <i v-if="localesWithGaps.includes(locale)" class="size-1.5 rounded-full bg-warning" :title="t('form.incomplete_translation')" />
                </button>
            </div>

            <template v-if="isLoaded">
                <span class="flex items-center gap-1.5 px-2 text-sm before:size-1.5 before:rounded-full max-md:px-1" :class="saveStatusClass" :title="saveStatus.label"><span class="max-md:sr-only">{{ saveStatus.label }}</span></span>

                <UiButton v-if="schema?.previewable" :aria-pressed="isPreviewOpen" :title="t('form.actions.preview')" @click="isPreviewOpen = !isPreviewOpen"><UiIcon name="eye" :size="14" /> <span class="max-md:sr-only">{{ t('form.actions.preview') }}</span></UiButton>

                <div v-if="id && !schema?.singleton" class="more-actions relative">
                    <UiIconButton :label="t('form.actions.more')" aria-haspopup="menu" :aria-expanded="isMoreOpen" @click="isMoreOpen = !isMoreOpen"><UiIcon name="ellipsis" :size="16" /></UiIconButton>
                    <div v-if="isMoreOpen" :class="moreMenuClass" role="menu">
                        <button v-if="!isSaveShown" type="button" role="menuitem" :class="moreItemClass" :disabled="isSaving || isReadOnly" @click="runMoreAction(save)"><UiIcon name="check" :size="14" /> {{ t('common.actions.save') }}</button>
                        <button type="button" role="menuitem" :class="moreItemClass" :disabled="isSaving" @click="runMoreAction(duplicate)"><UiIcon name="copy" :size="14" /> {{ t('common.actions.duplicate') }}</button>
                        <button v-if="schema?.trashable" type="button" role="menuitem" :class="[moreItemClass, 'text-danger hover:text-danger']" :disabled="isSaving || isReadOnly" @click="runMoreAction(trash)">
                            <UiIcon name="trash" :size="14" /> {{ t('form.actions.trash') }}
                        </button>
                    </div>
                </div>

                <template v-if="isPublishable">
                    <UiButton v-if="isSaveShown" :disabled="isSaving || isReadOnly" @click="save">{{ t('common.actions.save') }}</UiButton>
                    <UiButton variant="primary" :disabled="isSaving || isReadOnly || !hasSomethingToPublish" @click="publish">
                        <UiIcon name="send" :size="14" /> <span class="max-md:sr-only">{{ publishLabel }}</span><span class="md:hidden" aria-hidden="true">{{ hasSomethingToPublish ? t('form.actions.publish') : publishLabel }}</span>
                    </UiButton>
                </template>
                <UiButton v-else variant="primary" :disabled="isSaving || isReadOnly" @click="save">
                    {{ isSaving ? t('common.actions.saving') : t('common.actions.save') }}
                </UiButton>
            </template>
        </header>

        <div v-if="isLoaded && isReadOnly" class="flex flex-wrap items-center gap-3 border-b border-line bg-warning-soft px-7 py-2.5 text-sm text-ink max-md:px-3" role="status">
            <UiIcon name="lock" :size="14" class="text-warning" />
            <p v-if="editLock.hasLost.value" class="flex-1">
                <strong>{{ editLock.lock.value?.userName ?? t('form.lock.someone') }}</strong> {{ t('form.lock.lost') }}
            </p>
            <p v-else class="flex-1">
                <strong>{{ editLock.lock.value?.userName ?? t('form.lock.someone') }}</strong>
                <template v-if="editLock.lock.value">{{ t('form.lock.editing_since', { duration: formatDuration(editLock.lock.value.lockedAt) }) }}</template>
                <template v-else>{{ t('form.lock.editing') }}</template>
            </p>
            <UiButton v-if="editLock.hasLost.value" @click="reloadPage">{{ t('form.lock.reload') }}</UiButton>
            <UiButton @click="takeOverLock">{{ editLock.hasLost.value ? t('form.lock.take_back') : t('form.lock.take_over') }}</UiButton>
        </div>

        <div v-if="!isLoaded" :class="canvasClass" aria-busy="true">
            <div :class="docClass" :aria-label="t('form.loading')"><div :class="[docBodyClass, 'flex min-h-80 flex-col gap-3.5']">
                <span :class="[skeletonClass, 'mb-1.5 h-8.5 w-[60%]']" />
                <span :class="[skeletonClass, 'mb-3.5 h-4.5 w-[78%]']" />
                <span :class="[skeletonClass, 'h-3.5 w-[92%]']" />
                <span :class="[skeletonClass, 'h-3.5 w-[55%]']" />
            </div></div>
        </div>

        <div v-else-if="schema" :class="isPreviewBeside ? 'grid grid-cols-2 items-start' : { [inspectorLayoutClass]: hasSideColumn }">
            <div :class="canvasClass">
                <div :class="[docClass, { 'opacity-70': isReadOnly }]" :inert="isReadOnly || isLeaving || undefined">
                    <div :class="docBodyClass" data-page @keydown="leaveWithArrows">
                    <FieldRenderer
                        v-for="(field, index) in pageFields"
                        v-show="isFieldVisible(field, values)"
                        :key="field.name"
                        v-model="values[field.name]"
                        :field="field"
                        :path="field.name"
                        :variant="index === 0 && field.type === 'text' ? 'title' : index === 1 && field.type === 'text' ? 'lead' : 'default'"
                        :autofocus="!id && index === 0 && field.type === 'text'"
                        layout="page"
                    />
                    </div>
                </div>

                <section
                    v-if="detailFields.length > 0"
                    v-show="hasVisibleDetails"
                    class="@container mx-auto mt-5 max-w-[800px] rounded-lg border border-ring-card bg-surface pt-7 pb-4"
                    :class="{ 'opacity-70': isReadOnly }"
                    :inert="isReadOnly || isLeaving || undefined"
                    aria-labelledby="item-details"
                >
                    <h2 id="item-details" class="mb-5 px-[clamp(18px,10cqi,80px)] font-semibold text-strong">{{ t('form.details') }}</h2>
                    <div class="grid grid-cols-1 gap-x-8 px-[clamp(18px,10cqi,80px)] @lg:grid-cols-2">
                        <FieldRenderer
                            v-for="field in detailFields"
                            v-show="isFieldVisible(field, values)"
                            :key="field.name"
                            v-model="values[field.name]"
                            :field="field"
                            :path="field.name"
                            :class="{ '@lg:col-span-2': !isShortField(field) }"
                        />
                    </div>
                </section>
            </div>

            <!-- Kept while the preview takes its place: the blocks put their settings in it. -->
            <PublicationPanel
                v-if="hasSideColumn"
                v-show="!isPreviewBeside"
                v-model:publish-start-at="publishStartAt"
                v-model:publish-end-at="publishEndAt"
                :publication="publication"
                :revisions="revisions"
                :has-revisions="schema.revisions"
                :is-busy="isSaving || isReadOnly"
                @unpublish="unpublish"
                @discard-draft="discardDraft"
                @restore="restoreRevision"
            >
                <template v-if="sidebarFields.length > 0" #settings>
                    <FieldRenderer
                        v-for="field in sidebarFields"
                        v-show="isFieldVisible(field, values)"
                        :key="field.name"
                        v-model="values[field.name]"
                        :field="field"
                        :path="field.name"
                        layout="stacked"
                        :class="{ 'opacity-70': isReadOnly }"
                        :inert="isReadOnly || isLeaving || undefined"
                    />
                </template>
            </PublicationPanel>

            <PreviewPanel
                v-if="isPreviewOpen"
                :module="module"
                :id="id"
                :values="values"
                :locale="editor.locale"
                :can-be-beside="isWide"
                :full-screen="!isPreviewBeside"
                @update:full-screen="isPreviewFullScreen = $event"
                @close="isPreviewOpen = false"
            />
        </div>
    </main>
</template>
