<script setup lang="ts">
import { t } from '../../i18n'
import UiButton from './UiButton.vue'

/** The end of a list loaded page after page: how much of it shows, and the button adding the next page. */
defineProps<{ shown: number; total: number; isLoading: boolean }>()

const emit = defineEmits<{ more: [] }>()
</script>

<template>
    <div class="flex flex-wrap items-center justify-center gap-3 pt-4 text-sm text-muted">
        <span class="tabular-nums" role="status">{{ t('common.load_more.shown', { shown, total }) }}</span>
        <UiButton :disabled="isLoading" @click="emit('more')">{{ isLoading ? t('common.loading') : t('common.load_more.action') }}</UiButton>
    </div>
</template>
