<script setup lang="ts">
import { computed } from 'vue'
import { t } from '../i18n'
import { useEditorStore } from '../stores/editor'
import type { FieldSchema } from '../types'
import BlocksField from './BlocksField.vue'
import FieldInput from './FieldInput.vue'

const props = withDefaults(
    defineProps<{
        field: FieldSchema
        modelValue: unknown
        path: string
        /**
         * page: on the sheet being written, images from edge to edge and texts without a frame.
         * row: label above, in a card. stacked: small label above, in the side column.
         * inline: inside a block, where text, rich text and images show their name as placeholder only.
         */
        layout?: 'page' | 'row' | 'stacked' | 'inline'
        variant?: 'default' | 'title' | 'lead'
        autofocus?: boolean
    }>(),
    { layout: 'row', variant: 'default', autofocus: false },
)

const emit = defineEmits<{ 'update:modelValue': [value: unknown] }>()

const editor = useEditorStore()

/** Fields drawn as the content they hold: inside a block they need no label. */
const isLabelHidden = computed(() => props.layout === 'inline' && ['text', 'rich-text', 'image'].includes(props.field.type))

const error = computed(() => {
    const ownError = editor.errorFor(props.path)

    return ownError ?? (props.field.translatable ? editor.errorFor(`${props.path}.${editor.locale}`) : null)
})

/** On the page an image needs no label: empty, its button says its name. */
const isPageLabelShown = computed(() => props.variant === 'default' && !(props.layout === 'page' && props.field.type === 'image'))

/** The label above a row: faint, darker while the field is being edited, red on error. */
const labelClass = computed(() => [
    'mb-1 flex items-center gap-2 text-xs font-medium select-none transition-[color]',
    error.value ? 'text-danger' : 'text-faint group-focus-within/row:text-ink',
])
</script>

<template>
    <BlocksField
        v-if="field.type === 'blocks'"
        :field="field"
        :model-value="modelValue"
        :path="path"
        @update:model-value="emit('update:modelValue', $event)"
    />

    <section v-else-if="layout === 'row' || layout === 'page'" class="group/row relative min-w-0 pb-5">
        <!-- The title and the lead show their name as placeholder only, like the page they make. -->
        <div v-if="isPageLabelShown" :class="labelClass">
            <span>{{ field.label }}<i v-if="field.required" class="ml-0.5 text-brand not-italic" :title="t('fields.required')">*</i></span>
            <span v-if="field.translatable" class="text-3xs font-semibold tracking-[0.06em] uppercase">{{ editor.locale }}</span>
        </div>
        <FieldInput :field="field" :model-value="modelValue" :path="path" :variant="variant" :autofocus="autofocus" :bare="layout === 'page' && ['rich-text', 'image'].includes(field.type)" :is-cover="layout === 'page'" @update:model-value="emit('update:modelValue', $event)" />
        <p v-if="field.note" class="mt-1 text-xs text-muted">{{ field.note }}</p>
        <p v-if="error" class="field-error">{{ error }}</p>
    </section>

    <div v-else-if="layout === 'inline'" class="min-w-0">
        <span v-if="!isLabelHidden" class="mb-1 block text-xs font-medium text-faint">{{ field.label }}<i v-if="field.required" class="ml-0.5 text-brand not-italic">*</i></span>
        <FieldInput
            :field="field"
            :model-value="modelValue"
            :path="path"
            :variant="variant"
            :autofocus="autofocus"
            bare
            @update:model-value="emit('update:modelValue', $event)"
        />
        <p v-if="field.note" class="mt-1 text-xs text-muted">{{ field.note }}</p>
        <p v-if="error" class="field-error">{{ error }}</p>
    </div>

    <div v-else>
        <span class="mb-1.5 block text-xs font-medium text-muted">{{ field.label }}<i v-if="field.required" class="ml-0.5 text-brand not-italic">*</i></span>
        <FieldInput :field="field" :model-value="modelValue" :path="path" :variant="variant" :autofocus="autofocus" @update:model-value="emit('update:modelValue', $event)" />
        <p v-if="field.note" class="mt-1 text-xs text-muted">{{ field.note }}</p>
        <p v-if="error" class="field-error">{{ error }}</p>
    </div>
</template>
