/**
 * The page is read as one text: the caret goes from a field or a block to the next with the
 * arrows, and from the title to the text with Enter.
 */
export type CaretPlace = 'start' | 'end'

/** Asks a rich text editor to take the caret, which it places itself. */
export const PLACE_CARET = 'adminphp:place-caret'

const textSelector = '.ProseMirror[contenteditable="true"], textarea, input[type="text"]'

/** Moves the caret to the text before (-1) or after (1) an element of the page; false at its ends. */
export function moveCaret(from: HTMLElement, direction: -1 | 1): boolean {
    const page = from.closest('[data-page]')

    if (!page) {
        return false
    }

    const texts = [...page.querySelectorAll<HTMLElement>(textSelector)].filter((text) => text.offsetParent !== null && !text.closest('dialog, [role="listbox"], [role="toolbar"]'))
    const target = texts[texts.indexOf(from) + direction]

    if (!texts.includes(from) || !target) {
        return false
    }

    const place: CaretPlace = direction === 1 ? 'start' : 'end'

    if (target instanceof HTMLTextAreaElement || target instanceof HTMLInputElement) {
        const position = place === 'start' ? 0 : target.value.length
        target.focus()
        target.setSelectionRange(position, position)
    } else {
        target.dispatchEvent(new CustomEvent<CaretPlace>(PLACE_CARET, { bubbles: true, detail: place }))
    }

    return true
}

/** The arrows leave a plain text field once the caret is at its start or its end. */
export function leaveWithArrows(event: KeyboardEvent): void {
    const field = event.target

    if (event.defaultPrevented || !(field instanceof HTMLTextAreaElement || (field instanceof HTMLInputElement && field.type === 'text')) || event.shiftKey || event.altKey || event.metaKey || event.ctrlKey || event.isComposing) {
        return
    }

    const isAtStart = field.selectionStart === 0 && field.selectionEnd === 0
    const isAtEnd = field.selectionStart === field.value.length && field.selectionEnd === field.value.length

    if ((event.key === 'ArrowUp' && isAtStart && moveCaret(field, -1)) || (event.key === 'ArrowDown' && isAtEnd && moveCaret(field, 1))) {
        event.preventDefault()
    }
}
