<script setup lang="ts">
import { Placeholder } from '@tiptap/extensions'
import StarterKit from '@tiptap/starter-kit'
import { EditorContent, useEditor, type JSONContent } from '@tiptap/vue-3'
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import UiButton from '../components/ui/UiButton.vue'
import UiIcon from '../components/ui/UiIcon.vue'
import { useLocalizedValue } from '../composables/useLocalizedValue'
import { t } from '../i18n'
import type { RichTextFieldSchema, RichTextTool } from '../types'

const props = defineProps<{
    field: RichTextFieldSchema
    modelValue: unknown
    autofocus?: boolean
    /**
     * Inside a block: no frame, and the formatting tools move into the block toolbar
     * while the text is being edited, as in Gutenberg.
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
        Placeholder.configure({ placeholder: () => (isMissingTranslation.value ? t('fields.not_translated') : props.bare ? props.field.label : t('fields.rich_text.placeholder')) }),
    ],
    content: value.value ?? '',
    onUpdate: ({ editor }) => {
        value.value = editor.isEmpty ? null : editor.getJSON()
    },
    onFocus: () => showToolsInBlock(),
    onBlur: () => {
        if (linkUrl.value === null) {
            formatTarget.value = null
        }
    },
})

const root = ref<HTMLElement | null>(null)
/** Place of the formatting tools in the toolbar of the block, while a bare editor has the focus. */
const formatTarget = ref<HTMLElement | null>(null)

/** The block gets selected by the same focus, so its toolbar is there after the next render. */
async function showToolsInBlock(): Promise<void> {
    if (!props.bare) {
        return
    }

    await nextTick()
    formatTarget.value = root.value?.closest('[data-block-id]')?.querySelector<HTMLElement>('[data-format-tools]') ?? null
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
 * The editor is created on mount and its DOM attached by EditorContent afterwards,
 * so autofocus waits for the next task before focusing.
 */
onMounted(() => {
    if (props.autofocus) {
        setTimeout(() => editor.value?.view.focus())
    }
})

onBeforeUnmount(() => editor.value?.destroy())

const frameClass =
    'rounded-lg border border-ring-control bg-surface transition-[border-color] focus-within:border-brand focus-within:outline-3 focus-within:outline-offset-0 focus-within:outline-brand-soft'
/** Drawn as the text it holds, like a bare text input: a soft background on hover and focus. */
const bareFrameClass = '-mx-2 rounded-sm px-2 transition-[background] hover:not-focus-within:bg-hover focus-within:bg-accent-soft'
const toolbarClass = 'flex flex-wrap items-center gap-0.5 rounded-t-lg border-b border-line bg-sunken px-1.5 py-1.25'

/** Clicking a tool keeps the focus in the text, so the tools stay where they are. */
function keepFocus(event: MouseEvent): void {
    if (props.bare) {
        event.preventDefault()
    }
}

const toolButtonClass = [
    'inline-grid size-7 place-items-center rounded-[7px] border-none bg-transparent p-0 text-muted',
    'transition-[background,color] aria-pressed:bg-brand-soft aria-pressed:text-brand',
    'hover:not-disabled:not-aria-pressed:bg-nav-hover hover:not-disabled:not-aria-pressed:text-ink',
]
</script>

<template>
    <div
        ref="root"
        :class="[bare ? bareFrameClass : frameClass, { '[&_.ProseMirror_p.is-editor-empty:first-child::before]:text-warning': isMissingTranslation }]"
    >
        <Teleport v-if="editor && field.tools.length > 0 && (!bare || formatTarget)" :to="formatTarget ?? 'body'" :disabled="!bare">
        <div :class="bare ? 'flex items-center gap-0.5' : toolbarClass" role="toolbar" :aria-label="t('fields.rich_text.toolbar', { field: field.label })" @mousedown="keepFocus">
            <template v-if="has('history')">
                <button type="button" :class="toolButtonClass" :title="t('fields.rich_text.undo')" :aria-label="t('fields.rich_text.undo')" :disabled="!editor.can().undo()" @click="editor.chain().focus().undo().run()">
                    <UiIcon name="undo" :size="15" />
                </button>
                <button type="button" :class="toolButtonClass" :title="t('fields.rich_text.redo')" :aria-label="t('fields.rich_text.redo')" :disabled="!editor.can().redo()" @click="editor.chain().focus().redo().run()">
                    <UiIcon name="redo" :size="15" />
                </button>
                <span class="mx-1 h-3.5 w-px bg-line" aria-hidden="true" />
            </template>

            <template v-if="has('heading')">
                <button type="button" :class="toolButtonClass" :title="t('fields.rich_text.heading')" :aria-label="t('fields.rich_text.heading')" :aria-pressed="editor.isActive('heading', { level: 2 })" @click="editor.chain().focus().toggleHeading({ level: 2 }).run()">
                    <UiIcon name="heading-2" :size="15" />
                </button>
                <button type="button" :class="toolButtonClass" :title="t('fields.rich_text.subheading')" :aria-label="t('fields.rich_text.subheading')" :aria-pressed="editor.isActive('heading', { level: 3 })" @click="editor.chain().focus().toggleHeading({ level: 3 }).run()">
                    <UiIcon name="heading-3" :size="15" />
                </button>
                <span class="mx-1 h-3.5 w-px bg-line" aria-hidden="true" />
            </template>

            <button v-if="has('bold')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.bold')" :aria-label="t('fields.rich_text.bold')" :aria-pressed="editor.isActive('bold')" @click="editor.chain().focus().toggleBold().run()">
                <UiIcon name="bold" :size="15" />
            </button>
            <button v-if="has('italic')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.italic')" :aria-label="t('fields.rich_text.italic')" :aria-pressed="editor.isActive('italic')" @click="editor.chain().focus().toggleItalic().run()">
                <UiIcon name="italic" :size="15" />
            </button>
            <button v-if="has('underline')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.underline')" :aria-label="t('fields.rich_text.underline')" :aria-pressed="editor.isActive('underline')" @click="editor.chain().focus().toggleUnderline().run()">
                <UiIcon name="underline" :size="15" />
            </button>
            <button v-if="has('strike')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.strike')" :aria-label="t('fields.rich_text.strike')" :aria-pressed="editor.isActive('strike')" @click="editor.chain().focus().toggleStrike().run()">
                <UiIcon name="strikethrough" :size="15" />
            </button>
            <button v-if="has('code')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.code')" :aria-label="t('fields.rich_text.code')" :aria-pressed="editor.isActive('code')" @click="editor.chain().focus().toggleCode().run()">
                <UiIcon name="code" :size="15" />
            </button>

            <span v-if="has('bulletList') || has('orderedList') || has('blockquote')" class="mx-1 h-3.5 w-px bg-line" aria-hidden="true" />

            <button v-if="has('bulletList')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.bullet_list')" :aria-label="t('fields.rich_text.bullet_list')" :aria-pressed="editor.isActive('bulletList')" @click="editor.chain().focus().toggleBulletList().run()">
                <UiIcon name="list" :size="15" />
            </button>
            <button v-if="has('orderedList')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.ordered_list')" :aria-label="t('fields.rich_text.ordered_list')" :aria-pressed="editor.isActive('orderedList')" @click="editor.chain().focus().toggleOrderedList().run()">
                <UiIcon name="list-ordered" :size="15" />
            </button>
            <button v-if="has('blockquote')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.blockquote')" :aria-label="t('fields.rich_text.blockquote')" :aria-pressed="editor.isActive('blockquote')" @click="editor.chain().focus().toggleBlockquote().run()">
                <UiIcon name="quote" :size="15" />
            </button>

            <span v-if="has('link') || has('horizontalRule')" class="mx-1 h-3.5 w-px bg-line" aria-hidden="true" />

            <button v-if="has('link')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.link')" :aria-label="t('fields.rich_text.link')" :aria-pressed="editor.isActive('link')" :aria-expanded="linkUrl !== null" @click="linkUrl === null ? openLinkForm() : (linkUrl = null)">
                <UiIcon name="link" :size="15" />
            </button>
            <button v-if="has('horizontalRule')" type="button" :class="toolButtonClass" :title="t('fields.rich_text.horizontal_rule')" :aria-label="t('fields.rich_text.horizontal_rule')" @click="editor.chain().focus().setHorizontalRule().run()">
                <UiIcon name="minus" :size="15" />
            </button>
        </div>
        </Teleport>

        <form v-if="linkUrl !== null" :class="bare ? 'mb-2 flex gap-1.5 rounded-lg border border-line bg-sunken p-1.5' : 'flex gap-1.5 border-b border-line p-1.5'" @submit.prevent="applyLink">
            <input
                ref="linkInput"
                class="h-8 min-w-0 flex-1 rounded-md border border-ring-control bg-surface px-2.5 text-ink focus:border-brand focus:outline-3 focus:outline-offset-0 focus:outline-brand-soft max-md:text-lg"
                v-model="linkUrl"
                type="text"
                inputmode="url"
                placeholder="https://…"
                :aria-label="t('fields.rich_text.link_url')"
                @keydown.esc.prevent="closeLinkForm"
            />
            <UiButton type="submit" variant="primary">{{ t('fields.rich_text.apply') }}</UiButton>
            <UiButton v-if="editor?.isActive('link')" @click="removeLink">{{ t('common.actions.remove') }}</UiButton>
        </form>

        <EditorContent :editor="editor" :class="['prose', { 'prose-bare': bare }]" />
    </div>
</template>
