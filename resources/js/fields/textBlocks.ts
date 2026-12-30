import type { JSONContent } from '@tiptap/vue-3'
import type { InjectionKey } from 'vue'
import { t } from '../i18n'
import type { BlockSchema, FieldSchema, RichTextFieldSchema, RichTextTool } from '../types'

/** Fields of a block written in the page; those marked `inSidebar()` go to the side column. */
export function bodyFields(schema: Pick<BlockSchema, 'fields'>): FieldSchema[] {
    return schema.fields.filter((field) => !field.sidebar)
}

/** The rich text a block is made of, when it holds nothing else in the page: a paragraph. */
export function textFieldOf(schema: BlockSchema): RichTextFieldSchema | null {
    const fields = bodyFields(schema)

    return fields.length === 1 && fields[0].type === 'rich-text' ? fields[0] : null
}

/** A plain text as a rich text document, one paragraph per line. */
export function textToDocument(text: string): JSONContent {
    const paragraphs = text.split(/\s*\n\s*/).filter((line) => line !== '')

    return { type: 'doc', content: paragraphs.map((line) => ({ type: 'paragraph', content: [{ type: 'text', text: line }] })) }
}

/** A shape a paragraph can take, offered by "/" with the blocks. */
export interface TextFormat {
    name: 'heading' | 'subheading' | 'bulletList' | 'orderedList' | 'blockquote' | 'horizontalRule'
    title: string
    icon: string
}

/** The shapes a text accepts, from the tools of its field. */
export function textFormats(tools: RichTextTool[]): TextFormat[] {
    const formats: (TextFormat & { tool: RichTextTool })[] = [
        { name: 'heading', tool: 'heading', title: t('fields.rich_text.heading'), icon: 'heading-2' },
        { name: 'subheading', tool: 'heading', title: t('fields.rich_text.subheading'), icon: 'heading-3' },
        { name: 'bulletList', tool: 'bulletList', title: t('fields.rich_text.bullet_list'), icon: 'list' },
        { name: 'orderedList', tool: 'orderedList', title: t('fields.rich_text.ordered_list'), icon: 'list-ordered' },
        { name: 'blockquote', tool: 'blockquote', title: t('fields.rich_text.blockquote'), icon: 'quote' },
        { name: 'horizontalRule', tool: 'horizontalRule', title: t('fields.rich_text.horizontal_rule'), icon: 'minus' },
    ]

    return formats.filter(({ tool }) => tools.includes(tool))
}

/** An empty text in a given shape, ready to be written in. */
export function formattedDocument(format: TextFormat['name']): JSONContent {
    const paragraph: JSONContent = { type: 'paragraph' }
    const contents: Record<TextFormat['name'], JSONContent[]> = {
        heading: [{ type: 'heading', attrs: { level: 2 } }],
        subheading: [{ type: 'heading', attrs: { level: 3 } }],
        bulletList: [{ type: 'bulletList', content: [{ type: 'listItem', content: [paragraph] }] }],
        orderedList: [{ type: 'orderedList', content: [{ type: 'listItem', content: [paragraph] }] }],
        blockquote: [{ type: 'blockquote', content: [paragraph] }],
        horizontalRule: [{ type: 'horizontalRule' }, paragraph],
    }

    return { type: 'doc', content: contents[format] }
}

/** What surrounds the "/" typed in a text, null when there is nothing. */
export interface SplitText {
    before: JSONContent | null
    after: JSONContent | null
}

/** Lets a text inside a block open the menu of blocks with "/", and insert the chosen one there. */
export interface SlashMenu {
    blocks: () => BlockSchema[]
    /** Whether the block is made of a text only, which can be cut in two. */
    isTextBlock: (blockId: string) => boolean
    /** Deletes a block left empty, the caret going back to the text before it. */
    removeEmpty: (blockId: string) => void
    insertFromText: (schema: BlockSchema, blockId: string, split: SplitText) => void
}

export const slashMenuKey: InjectionKey<SlashMenu | null> = Symbol('slashMenu')
