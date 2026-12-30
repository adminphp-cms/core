import type { JSONContent } from '@tiptap/vue-3'
import type { InjectionKey } from 'vue'
import type { BlockSchema, FieldSchema, RichTextFieldSchema } from '../types'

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
    insertFromText: (schema: BlockSchema, blockId: string, split: SplitText) => void
}

export const slashMenuKey: InjectionKey<SlashMenu | null> = Symbol('slashMenu')
