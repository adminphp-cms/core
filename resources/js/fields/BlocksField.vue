<script setup lang="ts">
import Sortable from 'sortablejs'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { t } from '../i18n'
import { ulid } from '../ulid'
import { useEditorStore } from '../stores/editor'
import type { BlockSchema, BlocksFieldSchema, BlockValue, FieldSchema } from '../types'
import UiCard from '../components/ui/UiCard.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import BlockInserter from './BlockInserter.vue'
import FieldRenderer from './FieldRenderer.vue'
import { isFieldVisible } from './visibility'
import { defaultValues } from './initialValues'

/**
 * Block editor, after Gutenberg: a block is selected by clicking or typing in it and gets a
 * toolbar (drag handle, move, duplicate, delete). Blocks are inserted from the "+" between
 * two blocks or from the appender at the end, where typing filters the menu ("/image").
 *
 * Shortcuts in a block: ⌘/Ctrl+Shift+D duplicates, Alt+Shift+↑/↓ moves, ⌘/Ctrl+Shift+⌫ deletes,
 * Escape leaves the block.
 */
const props = defineProps<{
    field: BlocksFieldSchema
    modelValue: unknown
    path: string
}>()

const emit = defineEmits<{ 'update:modelValue': [value: BlockValue[]] }>()

const editor = useEditorStore()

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
const isAppenderOpen = ref(false)
const appenderMenu = ref<InstanceType<typeof BlockInserter> | null>(null)
const appenderQuery = computed(() => appenderText.value.replace(/^\//, ''))

/** Fields of a block written in the page; those marked `inSidebar()` go to the side column. */
function bodyFields(schema: BlockSchema): FieldSchema[] {
    return schema.fields.filter((blockField) => !blockField.sidebar)
}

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

/** Deletes the block; one with content is confirmed first, as there is no undo yet. */
function remove(index: number): void {
    const block = blocks.value[index]

    if (!isEmpty(block.content) && !window.confirm(t('blocks.editor.confirm_delete', { title: schemasByType.value[block.type]?.title ?? block.type }))) {
        return
    }

    selectedId.value = null
    update(blocks.value.filter((_, blockIndex) => blockIndex !== index))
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
    } else if (event.key === 'Escape' && insertingAfter.value === null) {
        selectedId.value = null
        ;(event.target as HTMLElement).blur()
    }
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
    if (!isAppenderOpen.value) {
        isAppenderOpen.value = true

        return
    }

    appenderMenu.value?.onKeydown(event)
}

function closeAppender(): void {
    isAppenderOpen.value = false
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
        isAppenderOpen.value = false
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
    createSortable()
})

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown)
    sortable?.destroy()
})

const frameClass = (isSelected: boolean): string[] => [
    'relative -mx-4 rounded-lg border px-4 pt-5 pb-4 transition-[border-color,box-shadow] duration-150',
    isSelected ? 'border-brand-ring ring-3 ring-brand-soft' : 'border-transparent group-hover/block:border-line',
]
const toolbarClass = 'absolute -top-4 left-3 z-10 flex h-8 items-center gap-0.5 rounded-md border border-ring-card bg-surface px-1 shadow-popover'
const toolButtonClass = 'grid size-7 place-items-center rounded-[6px] border-none text-icon hover:not-disabled:bg-nav-hover hover:not-disabled:text-ink disabled:opacity-40'
const gapButtonClass = [
    'relative z-1 grid size-6 place-items-center rounded-full border-none bg-brand text-white shadow-popover transition-opacity duration-150',
    'opacity-0 group-hover/gap:opacity-100 focus-visible:opacity-100 aria-expanded:opacity-100 max-md:opacity-100',
]
</script>

<template>
    <div ref="root" class="min-w-0 pb-5">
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
                            <span class="absolute inset-x-0 top-1/2 h-px bg-brand-ring opacity-0 transition-opacity group-hover/gap:opacity-100" />
                            <button
                                type="button"
                                :class="gapButtonClass"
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

                        <div :class="frameClass(selectedId === block.id)">
                            <div v-if="selectedId === block.id" :class="toolbarClass" role="toolbar" :aria-label="t('blocks.editor.toolbar', { title: schemasByType[block.type]?.title ?? block.type })">
                                <span data-handle class="grid size-7 cursor-grab place-items-center rounded-[6px] text-faint hover:bg-nav-hover hover:text-ink active:cursor-grabbing" :title="t('blocks.editor.drag')">
                                    <UiIcon name="grip-vertical" :size="14" />
                                </span>
                                <span class="flex items-center gap-1.5 pr-1.5 pl-1 text-xs font-medium text-ink">
                                    <UiIcon :name="schemasByType[block.type]?.icon ?? 'square'" :size="14" />
                                    {{ schemasByType[block.type]?.title ?? block.type }}
                                </span>
                                <span class="mx-0.5 h-4 w-px bg-line" />
                                <!-- The text being edited puts its formatting tools here. -->
                                <span data-format-tools class="flex items-center gap-0.5 empty:hidden after:mx-0.5 after:h-4 after:w-px after:bg-line" />
                                <button type="button" :class="toolButtonClass" :title="t('blocks.editor.with_shortcut', { action: t('fields.actions.move_up'), keys: 'Alt+Shift+↑' })" :aria-label="t('fields.actions.move_up')" :disabled="index === 0" @click="move(index, -1)">
                                    <UiIcon name="arrow-up" :size="14" />
                                </button>
                                <button type="button" :class="toolButtonClass" :title="t('blocks.editor.with_shortcut', { action: t('fields.actions.move_down'), keys: 'Alt+Shift+↓' })" :aria-label="t('fields.actions.move_down')" :disabled="index === blocks.length - 1" @click="move(index, 1)">
                                    <UiIcon name="arrow-down" :size="14" />
                                </button>
                                <button type="button" :class="toolButtonClass" :title="t('blocks.editor.with_shortcut', { action: t('common.actions.duplicate'), keys: `${modifierKey}Shift+D` })" :aria-label="t('common.actions.duplicate')" @click="duplicate(index)">
                                    <UiIcon name="copy" :size="14" />
                                </button>
                                <button type="button" :class="toolButtonClass" :title="t('blocks.editor.with_shortcut', { action: t('common.actions.delete'), keys: `${modifierKey}Shift+⌫` })" :aria-label="t('common.actions.delete')" @click="remove(index)">
                                    <UiIcon name="trash" :size="14" />
                                </button>
                            </div>
                            <span
                                v-else
                                class="pointer-events-none absolute -top-2.5 left-3 flex items-center gap-1 bg-surface px-1 text-xs text-faint transition-colors group-hover/block:text-muted"
                            >
                                <UiIcon :name="schemasByType[block.type]?.icon ?? 'square'" :size="12" />
                                {{ schemasByType[block.type]?.title ?? block.type }}
                            </span>

                            <div class="flex min-w-0 flex-col gap-4">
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

                <!-- Appender: opens the menu of blocks, typing filters it ("/image"), Enter inserts. -->
                <div class="relative mt-3" data-appender>
                    <label
                        class="flex h-11 items-center gap-2 rounded-lg border border-dashed border-ring-hover px-3 text-muted transition-[border-color,background]
                            hover:border-brand-ring focus-within:border-brand-ring focus-within:bg-brand-soft"
                    >
                        <UiIcon name="plus" :size="15" />
                        <input
                            v-model="appenderText"
                            type="text"
                            class="min-w-0 flex-1 border-none bg-transparent p-0 font-sans text-sm text-ink outline-none placeholder:text-muted"
                            :placeholder="blocks.length === 0 ? t('blocks.editor.add_first') : t('blocks.editor.add_another')"
                            :aria-label="t('blocks.editor.add')"
                            aria-haspopup="listbox"
                            :aria-expanded="isAppenderOpen"
                            autocomplete="off"
                            @focus="isAppenderOpen = true"
                            @click="isAppenderOpen = true"
                            @input="isAppenderOpen = true"
                            @keydown="onAppenderKeydown"
                        />
                    </label>
                    <BlockInserter
                        v-if="isAppenderOpen"
                        ref="appenderMenu"
                        class="absolute top-full left-0 z-30 mt-1"
                        :blocks="field.blocks"
                        :query="appenderQuery"
                        @choose="insert($event, blocks.length - 1)"
                        @close="closeAppender"
                    />
                </div>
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
