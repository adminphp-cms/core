<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useLocalizedValue } from '../composables/useLocalizedValue'
import { t } from '../i18n'
import type { TextFieldSchema } from '../types'
import { moveCaret } from './caret'

const props = defineProps<{
    field: TextFieldSchema
    modelValue: unknown
    variant?: 'default' | 'title' | 'lead'
    autofocus?: boolean
    /** Part of the page being written: nothing but the text and the caret. */
    bare?: boolean
}>()

const emit = defineEmits<{ 'update:modelValue': [value: unknown] }>()

const { value, isMissingTranslation } = useLocalizedValue<string>(props, emit)

const textarea = ref<HTMLTextAreaElement | null>(null)
const input = ref<HTMLInputElement | null>(null)

function resize(): void {
    if (textarea.value) {
        textarea.value.style.height = 'auto'
        textarea.value.style.height = `${textarea.value.scrollHeight}px`
    }
}

function update(event: Event): void {
    const typed = (event.target as HTMLInputElement | HTMLTextAreaElement).value
    // Spaces are never part of an e-mail, an address or a number: a pasted value often brings some.
    const text = ['email', 'url', 'number'].includes(props.field.inputType) ? typed.trim() : typed

    value.value = text === '' ? null : text
}

/** Enter leaves the title for what follows; in the lead, Shift+Enter still breaks the line. */
function onEnter(event: KeyboardEvent): void {
    const variant = props.variant ?? 'default'

    if (event.isComposing || variant === 'default' || (variant === 'lead' && event.shiftKey)) {
        return
    }

    event.preventDefault()
    moveCaret(event.target as HTMLElement, 1)
}

/** A narrower field (the preview beside it) breaks its text into more lines. */
let lastWidth = 0
const widthObserver = new ResizeObserver(([entry]) => {
    if (entry.contentRect.width !== lastWidth) {
        lastWidth = entry.contentRect.width
        requestAnimationFrame(resize)
    }
})
onBeforeUnmount(() => widthObserver.disconnect())

onMounted(() => {
    resize()

    if (textarea.value) {
        widthObserver.observe(textarea.value)
    }

    if (props.autofocus) {
        ;(textarea.value ?? input.value)?.focus()
    }
})
watch(value, () => nextTick(resize))

/**
 * Inputs drawn as the text they hold: no frame, and a soft background on hover and focus outside the page.
 * Below 760px the default size is 16px so iOS does not zoom on focus.
 */
const inputClass = computed(() => [
    'block resize-none overflow-hidden border-none bg-transparent py-1 font-sans focus:[outline:none]',
    props.bare || (props.variant ?? 'default') !== 'default' ? 'w-full px-0' : '-mx-2 w-full rounded-sm px-2 transition-[background] hover:not-focus:bg-hover focus:bg-accent-soft',
])
/** Look of a text given by its field with `appearance()`. */
const appearanceClasses: Record<NonNullable<TextFieldSchema['appearance']>, string> = {
    heading: 'text-2xl leading-[1.25] font-semibold tracking-[-0.02em] text-strong',
    subheading: 'text-xl leading-[1.3] font-semibold tracking-[-0.01em] text-strong',
    quote: 'text-[20px] leading-[1.5] text-strong italic',
    caption: 'text-sm leading-[1.5] text-muted max-md:text-lg',
}
const variantClasses: Record<'default' | 'title' | 'lead', string> = {
    default: 'text-md leading-[1.6] font-normal text-ink max-md:text-lg',
    title: 'text-5xl leading-[1.1] font-bold tracking-[-0.035em] text-strong max-md:text-3xl',
    lead: 'text-[20px] leading-[1.45] font-normal text-muted',
}
/** Mobile keyboard of each kind of text. */
const inputModes: Record<TextFieldSchema['inputType'], 'text' | 'email' | 'url' | 'tel' | 'decimal'> = {
    text: 'text',
    email: 'email',
    url: 'url',
    tel: 'tel',
    number: 'decimal',
}

const placeholder = computed(() => (isMissingTranslation.value ? t('fields.not_translated') : (props.field.placeholder ?? props.field.label)))

const textClass = computed(() => [
    inputClass.value,
    props.field.appearance && (props.variant ?? 'default') === 'default' ? appearanceClasses[props.field.appearance] : variantClasses[props.variant ?? 'default'],
    isMissingTranslation.value ? 'placeholder:text-warning' : 'placeholder:text-faint',
])
</script>

<template>
    <textarea
        v-if="field.multiline || variant === 'title'"
        ref="textarea"
        :class="textClass"
        rows="1"
        :value="value ?? ''"
        :maxlength="field.maxLength"
        :placeholder="placeholder"
        :aria-label="field.label"
        @input="update"
        @keydown.enter="onEnter"
    />
    <input
        v-else
        ref="input"
        :type="field.inputType"
        :inputmode="inputModes[field.inputType]"
        :autocomplete="field.inputType === 'text' ? undefined : 'off'"
        :class="textClass"
        :value="value ?? ''"
        :maxlength="field.inputType === 'number' ? undefined : field.maxLength"
        :min="field.min ?? undefined"
        :max="field.max ?? undefined"
        :step="field.inputType === 'number' ? (field.step ?? 'any') : undefined"
        :placeholder="placeholder"
        :aria-label="field.label"
        @input="update"
        @keydown.enter="onEnter"
    />
</template>
