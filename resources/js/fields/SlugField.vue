<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import UiIcon from '../components/ui/UiIcon.vue'
import { useFormContext } from '../composables/useFormContext'
import { useLocalizedValue } from '../composables/useLocalizedValue'
import { config } from '../config'
import { t } from '../i18n'
import { slugify } from '../slugify'
import { useEditorStore } from '../stores/editor'
import type { SlugFieldSchema } from '../types'

const props = defineProps<{
    field: SlugFieldSchema
    modelValue: unknown
}>()

const emit = defineEmits<{ 'update:modelValue': [value: unknown] }>()

const { value } = useLocalizedValue<string>(props, emit)
const { values, isNew } = useFormContext()
const editor = useEditorStore()

/**
 * Text of the source field in the locale being edited (the default locale for a single slug).
 */
const sourceText = computed(() => {
    const source = values.value[props.field.from]

    if (source !== null && typeof source === 'object') {
        const translations = source as Record<string, unknown>
        const text = translations[props.field.translatable ? editor.locale : config.defaultLocale]

        return typeof text === 'string' ? text : ''
    }

    return typeof source === 'string' ? source : ''
})

const suggestion = computed(() => slugify(sourceText.value, props.field.maxLength))

/**
 * A new item's slug follows its title as long as nobody edits the slug by hand:
 * it stays empty or equal to the slug of the previous title.
 */
watch(sourceText, (newText, oldText) => {
    const current = value.value ?? ''

    if (isNew.value && (current === '' || current === slugify(oldText ?? '', props.field.maxLength))) {
        value.value = slugify(newText, props.field.maxLength) || null
    }
})

const input = ref<HTMLInputElement | null>(null)

function update(event: Event): void {
    const text = (event.target as HTMLInputElement).value

    value.value = text === '' ? null : text
}

/** Tidies what was typed as soon as the field is left, like the server will. */
function normalize(): void {
    if (value.value) {
        value.value = slugify(value.value, props.field.maxLength) || null
    }
}

function regenerate(): void {
    value.value = suggestion.value || null
    input.value?.focus()
}

/**
 * The page on the site, once the item is saved. Unpublished content answers "not found" there.
 */
const pageUrl = computed(() => (isNew.value || !value.value ? null : `${config.siteUrl.replace(/\/+$/, '')}${props.field.prefix}${value.value}`))

const canRegenerate = computed(() => suggestion.value !== '' && suggestion.value !== (value.value ?? ''))
</script>

<template>
    <div class="flex min-w-0 flex-col gap-1.5">
        <label
            class="flex h-[34px] min-w-0 items-center gap-1 rounded-md border border-ring-control bg-surface pr-1 pl-2.5 text-icon transition-[border-color]
                focus-within:border-brand focus-within:outline-3 focus-within:outline-offset-0 focus-within:outline-brand-soft"
        >
            <span class="max-w-[45%] truncate whitespace-nowrap text-faint" :title="field.prefix">{{ field.prefix }}</span>
            <input
                ref="input"
                class="min-w-0 flex-1 border-none bg-transparent p-0 font-sans text-base leading-none font-normal text-ink outline-none placeholder:text-faint max-md:text-lg"
                type="text"
                :value="value ?? ''"
                :maxlength="field.maxLength"
                :placeholder="suggestion || t('fields.slug.placeholder')"
                :aria-label="field.label"
                spellcheck="false"
                autocomplete="off"
                @input="update"
                @blur="normalize"
            />
            <button
                v-if="canRegenerate"
                type="button"
                class="grid size-7 flex-none place-items-center rounded-[6px] border-none text-icon hover:bg-nav-hover hover:text-ink"
                :title="t('fields.slug.regenerate')"
                :aria-label="t('fields.slug.regenerate')"
                @click="regenerate"
            >
                <UiIcon name="refresh" :size="14" />
            </button>
        </label>

        <a v-if="pageUrl" :href="pageUrl" target="_blank" rel="noopener" class="inline-flex w-fit items-center gap-1 text-xs text-muted hover:text-ink" :title="t('fields.slug.visible_once_published')">
            {{ t('fields.slug.view_page') }} <UiIcon name="external-link" :size="12" />
        </a>
        <p v-else-if="!value" class="text-xs text-faint">{{ t('fields.slug.from_title') }}</p>
    </div>
</template>
