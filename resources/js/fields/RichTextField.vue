<script setup lang="ts">
import { Placeholder } from '@tiptap/extensions'
import { Selection } from '@tiptap/pm/state'
import StarterKit from '@tiptap/starter-kit'
import { EditorContent, useEditor, type JSONContent } from '@tiptap/vue-3'
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import UiButton from '../components/ui/UiButton.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import { NARROW_SCREEN, useMediaQuery } from '../composables/useMediaQuery'
import { useLocalizedValue } from '../composables/useLocalizedValue'
import { t } from '../i18n'
import type { BlockSchema, RichTextFieldSchema, RichTextTool } from '../types'
import BlockInserter from './BlockInserter.vue'
import { moveCaret, PLACE_CARET, type CaretPlace } from './caret'
import { slashMenuKey, textFormats, type TextFormat } from './textBlocks'

const props = defineProps<{
    field: RichTextFieldSchema
    modelValue: unknown
    autofocus?: boolean
    /**
     * On the page being written: no frame, and the formatting tools show above the selected text only.
     */
    bare?: boolean
}>()

const emit = defineEmits<{ 'update:modelValue': [value: unknown] }>()

const { value, isMissingTranslation } = useLocalizedValue<JSONContent>(props, emit)

function has(tool: RichTextTool): boolean {
    return props.field.tools.includes(tool)
}

/**
 * Extensions of tools left out of the toolbar are disabled too,
 * so shortcuts and pasted content cannot bring their formatting in.
 */
const editor = useEditor({
    extensions: [
        StarterKit.configure({
            // No empty paragraph after a heading or a list: it would be saved, and shown on the site.
            trailingNode: false,
            heading: has('heading') ? { levels: [2, 3] } : false,
            bold: has('bold') ? {} : false,
            italic: has('italic') ? {} : false,
            underline: has('underline') ? {} : false,
            strike: has('strike') ? {} : false,
            code: has('code') ? {} : false,
            codeBlock: false,
            bulletList: has('bulletList') ? {} : false,
            orderedList: has('orderedList') ? {} : false,
            listItem: has('bulletList') || has('orderedList') ? {} : false,
            listKeymap: has('bulletList') || has('orderedList') ? {} : false,
            blockquote: has('blockquote') ? {} : false,
            horizontalRule: has('horizontalRule') ? {} : false,
            link: has('link') ? { openOnClick: false, autolink: true, defaultProtocol: 'https' } : false,
            undoRedo: has('history') ? {} : false,
        }),
        Placeholder.configure({ placeholder: () => (isMissingTranslation.value ? t('fields.not_translated') : t('fields.rich_text.placeholder')) }),
    ],
    content: value.value ?? '',
    editorProps: { handleKeyDown: (_, event) => onSlashKeydown(event) || onPageKeydown(event) },
    onTransaction: () => {
        updateSlashMenu()
        updateFormatBar()
    },
    onUpdate: ({ editor }) => {
        value.value = editor.isEmpty ? null : editor.getJSON()
    },
    onFocus: () => updateFormatBar(),
    onBlur: () => (slash.value = null),
})

const root = ref<HTMLElement | null>(null)

/** Bar of the formatting tools over the selected text, on the page being written. */
const formatBar = ref<{ top: number; left: number } | null>(null)
const formatBarElement = ref<HTMLElement | null>(null)
const isNarrow = useMediaQuery(NARROW_SCREEN)
/** The bar waits for the end of a selection made with the pointer, so it is never in its way. */
let isSelecting = false

async function updateFormatBar(): Promise<void> {
    const current = editor.value

    if (!props.bare || !current || linkUrl.value !== null) {
        return
    }

    const { from, to, empty } = current.state.selection

    if (!current.isFocused || isSelecting || (empty ? !current.isActive('link') : current.state.doc.textBetween(from, to).trim() === '')) {
        formatBar.value = null

        return
    }

    formatBar.value ??= { top: 0, left: 0 }
    await nextTick()

    if (formatBar.value && formatBarElement.value && root.value) {
        const frame = root.value.getBoundingClientRect()
        const start = current.view.coordsAtPos(from)
        const end = current.view.coordsAtPos(to, -1)
        const { offsetWidth: width, offsetHeight: height } = formatBarElement.value
        const center = start.top === end.top ? (start.left + end.right) / 2 : frame.left + frame.width / 2
        // Below the text under the header of the page, and on a phone, whose own menu shows above.
        const isBelow = isNarrow.value || start.top - height - 8 < 64

        formatBar.value = {
            top: (isBelow ? end.bottom + 8 : start.top - height - 8) - frame.top,
            left: Math.max(0, Math.min(center - frame.left - width / 2, frame.width - width)),
        }
    }
}

function onPointerDown(event: PointerEvent): void {
    if (props.bare && (event.target as HTMLElement).closest('.ProseMirror')) {
        isSelecting = true
        document.addEventListener('pointerup', onPointerUp, { once: true })
        document.addEventListener('pointercancel', onPointerUp, { once: true })
    }
}

function onPointerUp(): void {
    isSelecting = false
    // The selection is read by the editor after the event.
    setTimeout(updateFormatBar)
}

/** The bar goes with the focus, unless it went to the bar itself. */
function onFocusOut(event: FocusEvent): void {
    if (props.bare && !root.value?.contains(event.relatedTarget as Node | null)) {
        formatBar.value = null
        linkUrl.value = null
    }
}

function placeCaret(place: CaretPlace): void {
    if (editor.value) {
        const { doc } = editor.value.state
        const selection = place === 'start' ? Selection.atStart(doc) : Selection.atEnd(doc)
        editor.value.view.dispatch(editor.value.state.tr.setSelection(selection).scrollIntoView())
        editor.value.view.focus()
    }
}

function onPlaceCaret(event: Event): void {
    placeCaret((event as CustomEvent<CaretPlace>).detail)
}

/** The arrows go on to the text before and after, and Backspace deletes an empty block. */
function onPageKeydown(event: KeyboardEvent): boolean {
    const current = editor.value

    if (!props.bare || !current || event.isComposing || event.altKey) {
        return false
    }

    if ((event.metaKey || event.ctrlKey) && !event.shiftKey && event.key.toLowerCase() === 'k' && has('link')) {
        event.preventDefault()

        if (!current.state.selection.empty || current.isActive('link')) {
            openLinkForm()
        }

        return true
    }

    if (event.metaKey || event.ctrlKey || event.shiftKey || !current.state.selection.empty) {
        return false
    }

    const { $head } = current.state.selection
    const id = blockId()

    if (event.key === 'Backspace' && current.isEmpty && id !== null && slashMenu?.isTextBlock(id)) {
        slashMenu.removeEmpty(id)

        return true
    }

    const isUp = event.key === 'ArrowUp' || event.key === 'ArrowLeft'

    if (!isUp && event.key !== 'ArrowDown' && event.key !== 'ArrowRight') {
        return false
    }

    const edge = isUp ? Selection.atStart(current.state.doc) : Selection.atEnd(current.state.doc)
    const isLeaving = event.key === 'ArrowLeft' || event.key === 'ArrowRight' ? $head.pos === edge.head : $head.sameParent(edge.$head) && current.view.endOfTextblock(isUp ? 'up' : 'down')

    return isLeaving && moveCaret(current.view.dom, isUp ? -1 : 1)
}

/** Menu of blocks opened by a "/" at the start of a paragraph, inside a block of the block editor. */
const slashMenu = inject(slashMenuKey, null)
const slash = ref<{ query: string; top: number; left: number } | null>(null)
const slashInserter = ref<InstanceType<typeof BlockInserter> | null>(null)
/** Closed with Escape: it stays so until the "/" is gone. */
let isSlashDismissed = false

const slashFormats = textFormats(props.field.tools)
/** Blocks go between two texts: only a block that is nothing but a text can be cut to take one. */
const slashBlocks = computed(() => (slash.value && slashMenu?.isTextBlock(blockId() ?? '') ? slashMenu.blocks() : []))

function blockId(): string | null {
    return root.value?.closest<HTMLElement>('[data-block-id]')?.dataset.blockId ?? null
}

function updateSlashMenu(): void {
    if (!props.bare || !editor.value || !root.value) {
        return
    }

    const { $from, empty } = editor.value.state.selection
    // Only a paragraph of the text itself, not one inside a list or a quote.
    const match = empty && $from.depth === 1 && $from.parent.type.name === 'paragraph' ? /^\/([^\s/]*)$/.exec($from.parent.textContent) : null

    if (match === null || !editor.value.isFocused || (slashFormats.length === 0 && !slashMenu?.isTextBlock(blockId() ?? ''))) {
        slash.value = null
        isSlashDismissed = isSlashDismissed && match !== null

        return
    }

    if (!isSlashDismissed) {
        const cursor = editor.value.view.coordsAtPos($from.start())
        const frame = root.value.getBoundingClientRect()
        slash.value = { query: match[1], top: cursor.bottom - frame.top + 6, left: cursor.left - frame.left }
    }
}

function onSlashKeydown(event: KeyboardEvent): boolean {
    if (slash.value === null || event.isComposing || !['ArrowDown', 'ArrowUp', 'Enter', 'Escape'].includes(event.key)) {
        return false
    }

    if (event.key === 'Escape') {
        event.stopPropagation()
        closeSlashMenu()
    } else if (!slashInserter.value?.hasMatches) {
        return false
    } else {
        slashInserter.value.onKeydown(event)
    }

    return true
}

function closeSlashMenu(): void {
    slash.value = null
    isSlashDismissed = true
}

/** Gives the paragraph the chosen shape, in place of the "/". */
function chooseSlashFormat(name: TextFormat['name']): void {
    if (!editor.value) {
        return
    }

    const { $from } = editor.value.state.selection
    const chain = editor.value.chain().focus().deleteRange({ from: $from.start(), to: $from.end() })

    slash.value = null
    const commands: Record<TextFormat['name'], () => typeof chain> = {
        heading: () => chain.setHeading({ level: 2 }),
        subheading: () => chain.setHeading({ level: 3 }),
        bulletList: () => chain.toggleBulletList(),
        orderedList: () => chain.toggleOrderedList(),
        blockquote: () => chain.setBlockquote(),
        horizontalRule: () => chain.setHorizontalRule(),
    }
    commands[name]().run()
}

/** Cuts the text at the "/", which goes away, and puts the block there. */
function chooseSlashBlock(schema: BlockSchema): void {
    const id = blockId()

    if (!editor.value || id === null) {
        return
    }

    const index = editor.value.state.selection.$from.index(0)
    const nodes = editor.value.getJSON().content ?? []
    const part = (content: JSONContent[]): JSONContent | null => (content.some((node) => node.type !== 'paragraph' || node.content) ? { type: 'doc', content } : null)

    slash.value = null
    slashMenu?.insertFromText(schema, id, { before: part(nodes.slice(0, index)), after: part(nodes.slice(index + 1)) })
}

/**
 * Reloads the document when the value changes from outside (locale switch, reload).
 */
watch(value, (newValue) => {
    if (!editor.value) {
        return
    }

    const isSameDocument = JSON.stringify(newValue ?? null) === JSON.stringify(editor.value.isEmpty ? null : editor.value.getJSON())

    if (!isSameDocument) {
        editor.value.commands.setContent(newValue ?? '', { emitUpdate: false })
    }
})

/** Link being edited in the small form under the toolbar, or null when it is closed. */
const linkUrl = ref<string | null>(null)
const linkInput = ref<HTMLInputElement | null>(null)

async function openLinkForm(): Promise<void> {
    linkUrl.value = (editor.value?.getAttributes('link').href as string | undefined) ?? ''
    await nextTick()
    linkInput.value?.focus()
    linkInput.value?.select()
}

function closeLinkForm(): void {
    linkUrl.value = null
    editor.value?.commands.focus()
}

function applyLink(): void {
    const url = (linkUrl.value ?? '').trim()

    if (url === '') {
        removeLink()

        return
    }

    const href = /^(https?:\/\/|mailto:|tel:|\/|#)/i.test(url) ? url : `https://${url}`

    editor.value?.chain().focus().extendMarkRange('link').setLink({ href }).run()
    linkUrl.value = null
}

function removeLink(): void {
    editor.value?.chain().focus().extendMarkRange('link').unsetLink().run()
    linkUrl.value = null
}

/**
 * The editor is created on mount and its DOM attached by EditorContent in the next renders. The focus
 * is given in the same task, at the end of the text: keys typed meanwhile would be lost.
 */
onMounted(async () => {
    if (!props.autofocus) {
        return
    }

    for (let render = 0; render < 5 && !root.value?.querySelector('.ProseMirror'); render++) {
        await nextTick()
    }

    if (editor.value && root.value?.querySelector('.ProseMirror')) {
        placeCaret('end')
    }
})

onBeforeUnmount(() => editor.value?.destroy())

const frameClass =
    'rounded-md border border-ring-control bg-surface transition-[border-color] focus-within:border-brand focus-within:outline-3 focus-within:outline-offset-0 focus-within:outline-brand-soft'
const toolbarClass = 'flex flex-wrap items-center gap-0.5 rounded-t-md border-b border-line bg-sunken px-1.5 py-1.25'

const formatBarClass = 'flex max-w-full items-center gap-0.5 overflow-x-auto rounded-md border border-ring-card bg-surface p-1 shadow-popover'

/** Clicking a tool keeps the focus in the text, so the tools stay where they are. */
function keepFocus(event: MouseEvent): void {
    if (props.bare && !(event.target as HTMLElement).closest('input')) {
        event.preventDefault()
    }
}

const toolButtonClass = [
    'inline-grid size-7 flex-none place-items-center rounded-sm border-none bg-transparent p-0 text-muted',
    'transition-[background,color] aria-pressed:bg-brand-soft aria-pressed:text-brand',
    'hover:not-disabled:not-aria-pressed:bg-nav-hover hover:not-disabled:not-aria-pressed:text-ink',
]

interface Tool {
    tool: RichTextTool
    icon: string
    label: string
    isActive?: boolean
    isDisabled?: boolean
    run: () => void
}

/** The tools of the field, in groups set apart by a line. */
const toolGroups = computed<Tool[][]>(() => {
    const current = editor.value

    if (!current) {
        return []
    }

    const chain = () => current.chain().focus()
    const groups: Tool[][] = [
        [
            { tool: 'history', icon: 'undo', label: t('fields.rich_text.undo'), isDisabled: !current.can().undo?.(), run: () => chain().undo().run() },
            { tool: 'history', icon: 'redo', label: t('fields.rich_text.redo'), isDisabled: !current.can().redo?.(), run: () => chain().redo().run() },
        ],
        [
            { tool: 'heading', icon: 'heading-2', label: t('fields.rich_text.heading'), isActive: current.isActive('heading', { level: 2 }), run: () => chain().toggleHeading({ level: 2 }).run() },
            { tool: 'heading', icon: 'heading-3', label: t('fields.rich_text.subheading'), isActive: current.isActive('heading', { level: 3 }), run: () => chain().toggleHeading({ level: 3 }).run() },
        ],
        [
            { tool: 'bold', icon: 'bold', label: t('fields.rich_text.bold'), isActive: current.isActive('bold'), run: () => chain().toggleBold().run() },
            { tool: 'italic', icon: 'italic', label: t('fields.rich_text.italic'), isActive: current.isActive('italic'), run: () => chain().toggleItalic().run() },
            { tool: 'underline', icon: 'underline', label: t('fields.rich_text.underline'), isActive: current.isActive('underline'), run: () => chain().toggleUnderline().run() },
            { tool: 'strike', icon: 'strikethrough', label: t('fields.rich_text.strike'), isActive: current.isActive('strike'), run: () => chain().toggleStrike().run() },
            { tool: 'code', icon: 'code', label: t('fields.rich_text.code'), isActive: current.isActive('code'), run: () => chain().toggleCode().run() },
        ],
        [
            { tool: 'bulletList', icon: 'list', label: t('fields.rich_text.bullet_list'), isActive: current.isActive('bulletList'), run: () => chain().toggleBulletList().run() },
            { tool: 'orderedList', icon: 'list-ordered', label: t('fields.rich_text.ordered_list'), isActive: current.isActive('orderedList'), run: () => chain().toggleOrderedList().run() },
            { tool: 'blockquote', icon: 'quote', label: t('fields.rich_text.blockquote'), isActive: current.isActive('blockquote'), run: () => chain().toggleBlockquote().run() },
        ],
        [
            { tool: 'link', icon: 'link', label: t('fields.rich_text.link'), isActive: current.isActive('link'), run: () => (linkUrl.value === null ? openLinkForm() : closeLinkForm()) },
            { tool: 'horizontalRule', icon: 'minus', label: t('fields.rich_text.horizontal_rule'), run: () => chain().setHorizontalRule().run() },
        ],
    ]
    // Over a selection, only what changes it: the keyboard undoes, and "/" inserts.
    const isShown = ({ tool }: Tool): boolean => has(tool) && !(props.bare && (tool === 'history' || tool === 'horizontalRule'))

    return groups.map((group) => group.filter(isShown)).filter((group) => group.length > 0)
})
</script>

<template>
    <div
        ref="root"
        :class="[bare ? 'relative' : frameClass, { '[&_.ProseMirror_p.is-editor-empty:first-child::before]:text-warning': isMissingTranslation }]"
        @pointerdown="onPointerDown"
        @focusout="onFocusOut"
        @[PLACE_CARET]="onPlaceCaret"
    >
        <div v-if="editor && toolGroups.length > 0 && (!bare || formatBar)" ref="formatBarElement" :class="bare ? 'absolute z-30 max-w-full' : undefined" :style="bare && formatBar ? { top: `${formatBar.top}px`, left: `${formatBar.left}px` } : undefined" @mousedown="keepFocus">
            <div v-if="!bare || linkUrl === null" :class="bare ? formatBarClass : toolbarClass" role="toolbar" :aria-label="t('fields.rich_text.toolbar', { field: field.label })">
                <template v-for="(group, index) in toolGroups" :key="index">
                    <span v-if="index > 0" class="mx-1 h-3.5 w-px flex-none bg-line" aria-hidden="true" />
                    <button
                        v-for="tool in group"
                        :key="tool.icon"
                        type="button"
                        :class="toolButtonClass"
                        :title="tool.label"
                        :aria-label="tool.label"
                        :aria-pressed="tool.isActive"
                        :disabled="tool.isDisabled"
                        @click="tool.run()"
                    >
                        <UiIcon :name="tool.icon" :size="15" />
                    </button>
                </template>
            </div>

            <form v-if="linkUrl !== null" :class="bare ? [formatBarClass, 'w-90'] : 'flex gap-1.5 border-b border-line p-1.5'" @submit.prevent="applyLink">
                <input
                    ref="linkInput"
                    v-model="linkUrl"
                    class="h-8 min-w-0 flex-1 rounded-sm bg-surface px-2.5 text-ink max-md:text-lg"
                    :class="bare ? 'border-none outline-none' : 'border border-ring-control focus:border-brand focus:outline-3 focus:outline-offset-0 focus:outline-brand-soft'"
                    type="text"
                    inputmode="url"
                    placeholder="https://…"
                    :aria-label="t('fields.rich_text.link_url')"
                    @keydown.esc.prevent.stop="closeLinkForm"
                />
                <UiButton v-if="editor.isActive('link')" @click="removeLink">{{ t('common.actions.remove') }}</UiButton>
                <UiButton type="submit" variant="primary">{{ t('fields.rich_text.apply') }}</UiButton>
            </form>
        </div>

        <EditorContent :editor="editor" :class="['prose', { 'prose-bare': bare }]" />

        <BlockInserter
            v-if="slash"
            ref="slashInserter"
            class="absolute z-30"
            :style="{ top: `${slash.top}px`, left: `${slash.left}px` }"
            :formats="slashFormats"
            :blocks="slashBlocks"
            :query="slash.query"
            @choose="chooseSlashBlock"
            @format="chooseSlashFormat"
            @close="closeSlashMenu"
        />
    </div>
</template>
