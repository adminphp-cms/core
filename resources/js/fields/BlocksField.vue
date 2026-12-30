<script setup lang="ts">
import Sortable from 'sortablejs'
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue'
import { t } from '../i18n'
import { ulid } from '../ulid'
import { useToast } from '../composables/useToast'
import { useEditorStore } from '../stores/editor'
import type { BlockSchema, BlocksFieldSchema, BlockValue, FieldSchema } from '../types'
import UiCard from '../components/ui/UiCard.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import BlockInserter from './BlockInserter.vue'
import FieldRenderer from './FieldRenderer.vue'
import { isFieldVisible } from './visibility'
import { defaultValues } from './initialValues'
import { moveCaret } from './caret'
import { bodyFields, formattedDocument, slashMenuKey, textFieldOf, textFormats, textToDocument, type SplitText, type TextFormat } from './textBlocks'

/**
 * The text of the page, made of blocks. Nothing frames them: a handle in the margin, shown on hover
 * and in the block being edited, drags it and opens its actions. Blocks are inserted from the "+"
 * between two blocks, from the last line or in a text, by typing "/" and a name ("/image").
 * Any other text typed on the last line starts a paragraph.
 *
 * Shortcuts in a block: ⌘/Ctrl+Shift+D duplicates, Alt+Shift+↑/↓ moves, ⌘/Ctrl+Shift+⌫ deletes,
 * Escape leaves the block. The arrows go from one block to the next.
 */
const props = defineProps<{
    field: BlocksFieldSchema
    modelValue: unknown
    path: string
}>()

const emit = defineEmits<{ 'update:modelValue': [value: BlockValue[]] }>()

const editor = useEditorStore()
const toast = useToast()

const blocks = computed(() => (Array.isArray(props.modelValue) ? (props.modelValue as BlockValue[]) : []))
const schemasByType = computed(() => Object.fromEntries(props.field.blocks.map((block) => [block.type, block])))

const root = ref<HTMLElement | null>(null)
const list = ref<HTMLElement | null>(null)

const selectedId = ref<string | null>(null)
/** Block just inserted: its first field takes the focus when it mounts. */
const insertedBlockId = ref<string | null>(null)
/** Index after which the "+" menu between blocks is open (-1 = at the top), or null. */
const insertingAfter = ref<number | null>(null)

const appenderText = ref('')
/** Opened with its "+"; typing "/" opens it too. */
const isAppenderPressed = ref(false)
const appenderInput = ref<HTMLInputElement | null>(null)
const appenderMenu = ref<InstanceType<typeof BlockInserter> | null>(null)
const appenderQuery = computed(() => appenderText.value.replace(/^\//, ''))
const isAppenderOpen = computed(() => isAppenderPressed.value || appenderText.value !== '')

/** Side column card where the selected block shows its settings, found once a block is selected. */
const settingsTarget = ref<HTMLElement | null>(null)
const selectedIndex = computed(() => blocks.value.findIndex((block) => block.id === selectedId.value))
const selectedSettings = computed(() => {
    const block = blocks.value[selectedIndex.value]
    const schema = block ? schemasByType.value[block.type] : undefined
    const fields = schema?.fields.filter((blockField) => blockField.sidebar) ?? []

    return block && schema && fields.length > 0 ? { block, schema, fields } : null
})

watch(selectedId, () => {
    settingsTarget.value = document.getElementById('adminphp-block-settings')
})

const modifierKey = /Mac|iPhone|iPad/.test(navigator.userAgent) ? '⌘' : 'Ctrl+'

/** The message shown without block types, around the `allow()` method written as code. */
const [noneAllowedBefore, noneAllowedAfter = ''] = t('blocks.editor.none_allowed').split(':method')

function update(newBlocks: BlockValue[]): void {
    emit('update:modelValue', newBlocks)
}

function insert(schema: BlockSchema, afterIndex: number): void {
    const id = ulid()
    const newBlocks = [...blocks.value]
    newBlocks.splice(afterIndex + 1, 0, { id, type: schema.type, content: defaultValues(schema.fields) })
    insertingAfter.value = null
    closeAppender()
    insertedBlockId.value = id
    selectedId.value = id
    update(newBlocks)
}

/** The block written in when text is typed in the appender: the first one made of a rich text only. */
const textBlock = computed(() => props.field.blocks.find((schema) => textFieldOf(schema) !== null) ?? null)

function withText(schema: BlockSchema, content: Record<string, unknown>, text: unknown): Record<string, unknown> {
    const textField = textFieldOf(schema)!

    return { ...content, [textField.name]: textField.translatable ? { ...((content[textField.name] ?? {}) as object), [editor.locale]: text } : text }
}

/** Formats of the text started on the last line. */
const appenderFormats = computed(() => (textBlock.value ? textFormats(textFieldOf(textBlock.value)!.tools) : []))

function appendText(document: unknown): void {
    const schema = textBlock.value!
    const block: BlockValue = { id: ulid(), type: schema.type, content: withText(schema, defaultValues(schema.fields), document) }
    closeAppender()
    insertedBlockId.value = block.id
    selectedId.value = block.id
    update([...blocks.value, block])
}

/** Starts a paragraph with what was typed or pasted in the appender. */
function writeInAppender(text: string): void {
    if (textBlock.value !== null && text.trim() !== '' && !text.startsWith('/')) {
        appendText(textToDocument(text))
    }
}

function appendFormat(name: TextFormat['name']): void {
    appendText(formattedDocument(name))
}

function onAppenderInput(event: Event): void {
    // An accent being composed ("^" then "e") is waited for; in the menu opened with "+", typing filters.
    if (!(event as InputEvent).isComposing && !isAppenderPressed.value) {
        writeInAppender(appenderText.value)
    }
}

function onAppenderPaste(event: ClipboardEvent): void {
    const text = event.clipboardData?.getData('text/plain') ?? ''

    if (textBlock.value !== null && appenderText.value === '' && text.trim() !== '' && !text.startsWith('/')) {
        event.preventDefault()
        writeInAppender(text)
    }
}

/**
 * Inserts the block chosen with "/" in a text, where it was typed: the text is cut there, and
 * what followed goes on in a block of the same type. An empty paragraph is replaced.
 */
function insertFromText(schema: BlockSchema, blockId: string, { before, after }: SplitText): void {
    const index = blocks.value.findIndex((block) => block.id === blockId)
    const block = blocks.value[index]
    const blockSchema = block && schemasByType.value[block.type]

    if (!blockSchema) {
        return
    }

    const inserted: BlockValue = { id: ulid(), type: schema.type, content: defaultValues(schema.fields) }
    let replacement: BlockValue[]

    if (before === null) {
        const rest: BlockValue = { ...block, content: withText(blockSchema, block.content, after) }
        replacement = isEmpty(rest.content) ? [inserted] : [inserted, rest]
    } else {
        replacement = [{ ...block, content: withText(blockSchema, block.content, before) }, inserted]

        if (after !== null) {
            replacement.push({ id: ulid(), type: block.type, content: withText(blockSchema, defaultValues(blockSchema.fields), after) })
        }
    }

    const newBlocks = [...blocks.value]
    newBlocks.splice(index, 1, ...replacement)
    insertedBlockId.value = inserted.id
    selectedId.value = inserted.id
    update(newBlocks)
}

function isTextBlock(blockId: string): boolean {
    const schema = schemasByType.value[blocks.value.find((block) => block.id === blockId)?.type ?? '']

    return schema !== undefined && textFieldOf(schema) !== null
}

/** The empty text goes, and the caret is back at the end of what precedes it. */
async function removeEmpty(blockId: string): Promise<void> {
    const text = list.value?.querySelector<HTMLElement>(`[data-block-id="${blockId}"] .ProseMirror`)

    if (text && !moveCaret(text, -1)) {
        appenderInput.value?.focus()
    }

    update(blocks.value.filter((block) => block.id !== blockId))
}

/** In a text, "/" offers the other blocks: a text in a text is a paragraph. */
provide(slashMenuKey, { blocks: () => props.field.blocks.filter((schema) => schema !== textBlock.value), isTextBlock, removeEmpty, insertFromText })

/** Moves a block, keeping the focus where it was: the browser drops it from moved nodes. */
async function move(index: number, offset: -1 | 1): Promise<void> {
    const target = index + offset

    if (target < 0 || target >= blocks.value.length) {
        return
    }

    const focused = document.activeElement as HTMLElement | null
    const newBlocks = [...blocks.value]
    ;[newBlocks[index], newBlocks[target]] = [newBlocks[target], newBlocks[index]]
    update(newBlocks)

    await nextTick()
    focused?.focus({ preventScroll: true })
    list.value?.querySelector(`[data-block-id="${newBlocks[target].id}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' })
}

/**
 * Copies of the repeater rows of a content, with new ids: the rows of a duplicated block are its own.
 */
function withNewRowIds(fields: FieldSchema[], content: Record<string, unknown>): Record<string, unknown> {
    const copy = { ...content }

    for (const field of fields) {
        if (field.type === 'repeater' && Array.isArray(copy[field.name])) {
            copy[field.name] = (copy[field.name] as Record<string, unknown>[]).map((row) => ({ ...withNewRowIds(field.fields, row), id: ulid() }))
        }
    }

    return copy
}

function duplicate(index: number): void {
    const block = blocks.value[index]
    const schema = schemasByType.value[block.type]
    // The content is a reactive proxy, which structuredClone() refuses: it goes through JSON, as it is saved.
    const content = JSON.parse(JSON.stringify(block.content)) as Record<string, unknown>
    const copy: BlockValue = { id: ulid(), type: block.type, content: schema ? withNewRowIds(schema.fields, content) : content }

    const newBlocks = [...blocks.value]
    newBlocks.splice(index + 1, 0, copy)
    selectedId.value = copy.id
    update(newBlocks)
}

function isEmpty(value: unknown): boolean {
    if (value === null || value === undefined || value === false) {
        return true
    }

    if (typeof value === 'string') {
        return value.trim() === ''
    }

    if (Array.isArray(value)) {
        return value.every(isEmpty)
    }

    return typeof value === 'object' ? Object.values(value as Record<string, unknown>).every(isEmpty) : false
}

/** A block starting with a text that looks like a quote is drawn as one, with its author. */
function isQuote(block: BlockValue): boolean {
    const field = bodyFields(schemasByType.value[block.type] ?? { fields: [] })[0]

    return field?.type === 'text' && field.appearance === 'quote'
}

/** Last block deleted, while it can be put back. */
const removed = ref<{ block: BlockValue; index: number } | null>(null)

/** Deletes the block; one with content can be put back for a few seconds. */
function remove(index: number): void {
    const block = blocks.value[index]

    selectedId.value = null
    update(blocks.value.filter((_, blockIndex) => blockIndex !== index))

    if (!isEmpty(block.content)) {
        removed.value = { block, index }
        toast.success(t('blocks.editor.deleted', { title: schemasByType.value[block.type]?.title ?? block.type }), {
            label: t('fields.rich_text.undo'),
            run: restoreRemoved,
        })
    }
}

function restoreRemoved(): void {
    if (removed.value === null) {
        return
    }

    const { block, index } = removed.value
    const newBlocks = [...blocks.value]
    newBlocks.splice(index, 0, block)
    removed.value = null
    selectedId.value = block.id
    update(newBlocks)
}

/** ⌘/Ctrl+Z puts the deleted block back, unless a text is being edited: it has its own undo. */
function onDocumentKeydown(event: KeyboardEvent): void {
    const target = event.target as HTMLElement
    const isUndo = (event.metaKey || event.ctrlKey) && !event.shiftKey && event.key.toLowerCase() === 'z'

    if (isUndo && removed.value !== null && toast.state.value.action !== null && !target.closest('input, textarea, [contenteditable="true"]')) {
        event.preventDefault()
        toast.hide()
        restoreRemoved()
    }
}

function updateContent(index: number, fieldName: string, value: unknown): void {
    update(blocks.value.map((block, blockIndex) => (blockIndex === index ? { ...block, content: { ...block.content, [fieldName]: value } } : block)))
}

function onBlockKeydown(event: KeyboardEvent, index: number): void {
    const hasModifier = event.metaKey || event.ctrlKey

    if (hasModifier && event.shiftKey && event.key.toLowerCase() === 'd') {
        event.preventDefault()
        duplicate(index)
    } else if (event.altKey && event.shiftKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
        event.preventDefault()
        move(index, event.key === 'ArrowUp' ? -1 : 1)
    } else if (hasModifier && event.shiftKey && event.key === 'Backspace') {
        event.preventDefault()
        remove(index)
    } else if (event.key === 'Escape' && openActionsId.value !== null) {
        openActionsId.value = null
    } else if (event.key === 'Escape' && insertingAfter.value === null) {
        selectedId.value = null
        ;(event.target as HTMLElement).blur()
    }
}

/** Block whose actions are open, from its handle. */
const openActionsId = ref<string | null>(null)

interface BlockAction {
    label: string
    icon: string
    keys: string
    isDisabled?: boolean
    isDanger?: boolean
    run: () => void
}

function actionsOf(index: number): BlockAction[] {
    return [
        { label: t('fields.actions.move_up'), icon: 'arrow-up', keys: 'Alt+Shift+↑', isDisabled: index === 0, run: () => move(index, -1) },
        { label: t('fields.actions.move_down'), icon: 'arrow-down', keys: 'Alt+Shift+↓', isDisabled: index === blocks.value.length - 1, run: () => move(index, 1) },
        { label: t('common.actions.duplicate'), icon: 'copy', keys: `${modifierKey}Shift+D`, run: () => duplicate(index) },
        { label: t('common.actions.delete'), icon: 'trash', keys: `${modifierKey}Shift+⌫`, isDanger: true, run: () => remove(index) },
    ]
}

function runAction(action: BlockAction): void {
    openActionsId.value = null
    action.run()
}

/** Clicking or typing in a block selects it; its insertion point ("+" above it) does not. */
function selectFrom(event: Event, blockId: string): void {
    if (!(event.target as HTMLElement).closest('[data-inserter]')) {
        selectedId.value = blockId
    }
}

function toggleInserter(afterIndex: number): void {
    insertingAfter.value = insertingAfter.value === afterIndex ? null : afterIndex
}

function onAppenderKeydown(event: KeyboardEvent): void {
    if (isAppenderOpen.value && event.key !== 'Backspace') {
        appenderMenu.value?.onKeydown(event)
    } else if (event.key === 'Backspace' && appenderText.value === '' && blocks.value.length > 0) {
        event.preventDefault()
        closeAppender()
        moveCaret(event.target as HTMLElement, -1)
    }
}

async function toggleAppender(): Promise<void> {
    isAppenderPressed.value = !isAppenderPressed.value
    appenderText.value = ''
    await nextTick()
    appenderInput.value?.focus()
}

function closeAppender(): void {
    isAppenderPressed.value = false
    appenderText.value = ''
}

/** A press outside the editor leaves the selected block and closes the menus. */
function onDocumentPointerDown(event: PointerEvent): void {
    const target = event.target as HTMLElement

    // The settings of the block and the dialogs it opens (media picker) keep it selected.
    if (!root.value?.contains(target) && !target.closest('#adminphp-block-settings, [role="dialog"]')) {
        selectedId.value = null
    }

    if (!target.closest('[data-inserter]')) {
        insertingAfter.value = null
    }

    if (!target.closest('[data-appender]')) {
        closeAppender()
    }

    if (!target.closest('[data-block-actions]')) {
        openActionsId.value = null
    }
}

/** Drag and drop by the handle. SortableJS moves the node: it goes back, and Vue redraws from the new order. */
let sortable: Sortable | null = null

function createSortable(): void {
    if (!list.value) {
        return
    }

    sortable = Sortable.create(list.value, {
        handle: '[data-handle]',
        draggable: '[data-block-id]',
        animation: 150,
        forceFallback: true,
        fallbackClass: 'sortable-fallback',
        fallbackOnBody: true,
        ghostClass: 'opacity-40',
        onEnd: ({ item, from, oldIndex, newIndex }) => {
            if (oldIndex === undefined || newIndex === undefined || oldIndex === newIndex) {
                return
            }

            from.removeChild(item)
            from.insertBefore(item, from.children[oldIndex] ?? null)

            const newBlocks = [...blocks.value]
            const [moved] = newBlocks.splice(oldIndex, 1)
            newBlocks.splice(newIndex, 0, moved)
            update(newBlocks)
        },
    })
}

onMounted(() => {
    document.addEventListener('pointerdown', onDocumentPointerDown)
    document.addEventListener('keydown', onDocumentKeydown)
    createSortable()
})

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown)
    document.removeEventListener('keydown', onDocumentKeydown)

    if (removed.value !== null) {
        toast.hide()
    }

    sortable?.destroy()
})

/** A text shows its caret; the other blocks are ringed while they are edited. */
const frameClass = (block: BlockValue): string[] => [
    'relative rounded-sm transition-[outline-color] duration-150',
    isTextBlock(block.id) ? '' : `outline-2 outline-offset-8 outline-solid ${selectedId.value === block.id ? 'outline-ring-control' : 'outline-transparent'}`,
]
/** In the left margin of the sheet; at the end of the line above the block where there is no margin. */
const handleClass = [
    'absolute top-1 right-full z-20 pr-2 transition-opacity duration-150 group-hover/block:opacity-100 focus-within:opacity-100',
    'max-md:top-auto max-md:right-0 max-md:bottom-full max-md:pr-0',
]
const marginButtonClass = 'grid size-7 place-items-center rounded-sm border-none text-icon transition-[background,color] hover:bg-nav-hover hover:text-ink aria-expanded:bg-nav-hover aria-expanded:text-ink'
const actionsClass = 'absolute top-full left-0 z-30 mt-1 w-60 rounded-md border border-ring-card bg-surface p-1 shadow-popover animate-[pop-in_150ms_var(--ease-snappy)] max-md:right-0 max-md:left-auto'
const gapButtonClass = [
    'relative z-1 grid size-6 place-items-center rounded-full border border-ring-control bg-surface text-muted transition-[opacity,color] duration-150 hover:text-ink',
    'opacity-0 group-hover/gap:opacity-100 focus-visible:opacity-100 aria-expanded:opacity-100',
]
</script>

<template>
    <div ref="root" class="min-w-0">
        <div>
            <p v-if="editor.errorFor(path)" class="field-error mb-2">{{ editor.errorFor(path) }}</p>

            <p v-if="field.blocks.length === 0" class="m-0 rounded-md border border-dashed border-line px-3 py-2.5 text-sm text-faint">
                {{ noneAllowedBefore }}<code>allow()</code>{{ noneAllowedAfter }}
            </p>

            <template v-else>
                <div ref="list">
                    <section
                        v-for="(block, index) in blocks"
                        :key="block.id"
                        class="group/block relative"
                        :data-block-id="block.id"
                        @focusin="selectFrom($event, block.id)"
                        @pointerdown="selectFrom($event, block.id)"
                        @keydown="onBlockKeydown($event, index)"
                    >
                        <!-- Insertion point before the block: a "+" shown on hover. -->
                        <div class="group/gap relative flex h-6 items-center justify-center" data-inserter>
                            <span class="absolute inset-x-0 top-1/2 h-px bg-ring-control opacity-0 transition-opacity group-hover/gap:opacity-100" />
                            <button
                                type="button"
                                :class="[gapButtonClass, { 'max-md:opacity-100': selectedId === block.id }]"
                                aria-haspopup="listbox"
                                :aria-expanded="insertingAfter === index - 1"
                                :aria-label="t('blocks.editor.insert_here')"
                                :title="t('blocks.editor.insert_here')"
                                @click="toggleInserter(index - 1)"
                            >
                                <UiIcon name="plus" :size="14" />
                            </button>
                            <BlockInserter
                                v-if="insertingAfter === index - 1"
                                class="absolute top-full left-1/2 z-30 -translate-x-1/2"
                                :blocks="field.blocks"
                                @choose="insert($event, index - 1)"
                                @close="insertingAfter = null"
                            />
                        </div>

                        <div :class="frameClass(block)">
                            <div :class="[handleClass, selectedId === block.id || openActionsId === block.id ? 'opacity-100' : 'opacity-0']" data-block-actions>
                                <button
                                    type="button"
                                    data-handle
                                    :class="[marginButtonClass, 'cursor-grab active:cursor-grabbing']"
                                    aria-haspopup="menu"
                                    :aria-expanded="openActionsId === block.id"
                                    :aria-label="t('blocks.editor.toolbar', { title: schemasByType[block.type]?.title ?? block.type })"
                                    :title="t('blocks.editor.handle')"
                                    @click="openActionsId = openActionsId === block.id ? null : block.id"
                                >
                                    <UiIcon name="grip-vertical" :size="16" />
                                </button>
                                <div v-if="openActionsId === block.id" :class="actionsClass" role="menu" @mousedown.prevent>
                                    <p class="flex items-center gap-2 px-2.5 pt-1.5 pb-2 text-xs font-medium text-muted">
                                        <UiIcon :name="schemasByType[block.type]?.icon ?? 'square'" :size="14" />
                                        {{ schemasByType[block.type]?.title ?? block.type }}
                                    </p>
                                    <button
                                        v-for="action in actionsOf(index)"
                                        :key="action.icon"
                                        type="button"
                                        role="menuitem"
                                        class="flex h-8.5 w-full items-center gap-2.5 rounded-sm border-none px-2.5 text-left text-sm hover:not-disabled:bg-nav-hover"
                                        :class="action.isDanger ? 'text-danger' : 'text-ink'"
                                        :disabled="action.isDisabled"
                                        @click="runAction(action)"
                                    >
                                        <UiIcon :name="action.icon" :size="14" />
                                        <span class="flex-1">{{ action.label }}</span>
                                        <kbd class="font-sans text-xs text-faint max-md:hidden">{{ action.keys }}</kbd>
                                    </button>
                                </div>
                            </div>

                            <div class="flex min-w-0 flex-col" :class="isQuote(block) ? 'gap-1 border-l-3 border-brand pl-5' : 'gap-3'">
                                <template v-if="schemasByType[block.type]">
                                    <FieldRenderer
                                        v-for="(blockField, fieldIndex) in bodyFields(schemasByType[block.type])"
                                        v-show="isFieldVisible(blockField, block.content)"
                                        :key="blockField.name"
                                        :field="blockField"
                                        :model-value="block.content[blockField.name]"
                                        :path="`${path}.${index}.content.${blockField.name}`"
                                        :autofocus="fieldIndex === 0 && block.id === insertedBlockId"
                                        layout="inline"
                                        @update:model-value="updateContent(index, blockField.name, $event)"
                                    />
                                </template>
                                <p v-else class="field-error">{{ t('blocks.editor.unknown_type', { type: block.type }) }}</p>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- The last line: text starts a paragraph, "/" filters the menu ("/image"), Enter inserts. -->
                <div class="relative pt-5" data-appender>
                    <div class="relative flex items-center">
                        <button
                            type="button"
                            :class="[marginButtonClass, 'absolute right-full mr-2 max-md:static max-md:mr-1.5 max-md:-ml-1.5']"
                            :aria-label="t('blocks.editor.add')"
                            :title="t('blocks.editor.add')"
                            aria-haspopup="listbox"
                            :aria-expanded="isAppenderOpen"
                            @click="toggleAppender"
                        >
                            <UiIcon name="plus" :size="18" />
                        </button>
                        <input
                            ref="appenderInput"
                            v-model="appenderText"
                            type="text"
                            class="min-w-0 flex-1 border-none bg-transparent p-0 font-sans text-xl leading-[1.6] text-ink outline-none placeholder:text-faint"
                            :placeholder="blocks.length === 0 ? t('blocks.editor.add_first') : t('blocks.editor.add_another')"
                            :aria-label="t('blocks.editor.add')"
                            autocomplete="off"
                            @input="onAppenderInput"
                            @compositionend="!isAppenderPressed && writeInAppender(appenderText)"
                            @paste="onAppenderPaste"
                            @keydown="onAppenderKeydown"
                        />
                    </div>
                    <BlockInserter
                        v-if="isAppenderOpen"
                        ref="appenderMenu"
                        class="absolute top-full left-0 z-30 mt-1"
                        :formats="appenderFormats"
                        :blocks="field.blocks"
                        :query="appenderQuery"
                        @choose="insert($event, blocks.length - 1)"
                        @format="appendFormat"
                        @close="closeAppender"
                    />
                </div>
                <!-- A click in the blank of the sheet goes on writing. -->
                <div class="h-28 cursor-text" aria-hidden="true" @click="appenderInput?.focus()" />
            </template>
        </div>

        <Teleport v-if="settingsTarget && selectedSettings" :to="settingsTarget">
            <UiCard :title="t('blocks.editor.settings', { title: selectedSettings.schema.title })">
                <template #actions>
                    <UiIcon :name="selectedSettings.schema.icon" :size="14" class="text-icon" />
                </template>
                <div class="flex flex-col gap-4">
                    <FieldRenderer
                        v-for="blockField in selectedSettings.fields"
                        v-show="isFieldVisible(blockField, selectedSettings.block.content)"
                        :key="`${selectedSettings.block.id}.${blockField.name}`"
                        :field="blockField"
                        :model-value="selectedSettings.block.content[blockField.name]"
                        :path="`${path}.${selectedIndex}.content.${blockField.name}`"
                        layout="stacked"
                        @update:model-value="updateContent(selectedIndex, blockField.name, $event)"
                    />
                </div>
            </UiCard>
        </Teleport>
    </div>
</template>
