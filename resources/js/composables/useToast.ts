import { readonly, shallowRef } from 'vue'

export type ToastTone = 'success' | 'error'

/** A button in the message, to undo what was just done. */
export interface ToastAction {
    label: string
    run: () => void
}

const state = shallowRef<{ message: string; tone: ToastTone; isVisible: boolean; action: ToastAction | null }>({
    message: '',
    tone: 'success',
    isVisible: false,
    action: null,
})
let hideTimer: ReturnType<typeof setTimeout> | undefined

function hide(): void {
    clearTimeout(hideTimer)
    state.value = { ...state.value, isVisible: false, action: null }
}

function show(message: string, tone: ToastTone, action: ToastAction | null = null): void {
    clearTimeout(hideTimer)
    state.value = { message, tone, isVisible: true, action }
    // Errors and actions stay longer: they ask the user to do something.
    hideTimer = setTimeout(hide, action ? 8000 : tone === 'error' ? 5000 : 2500)
}

/**
 * The admin's single notification line, shown at the bottom of the screen by UiToaster.
 * The message stays in place while it fades out.
 */
export function useToast() {
    return {
        state: readonly(state),
        success: (message: string, action?: ToastAction) => show(message, 'success', action),
        error: (message: string) => show(message, 'error'),
        hide,
    }
}
