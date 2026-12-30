<script setup lang="ts">
import { useToast } from '../../composables/useToast'

const { state, hide } = useToast()

function runAction(): void {
    const action = state.value.action
    hide()
    action?.run()
}
</script>

<template>
    <div class="toast" :class="{ on: state.isVisible, 'bg-danger!': state.tone === 'error' }" :role="state.tone === 'error' ? 'alert' : 'status'">
        {{ state.message }}
        <button v-if="state.action" type="button" class="pointer-events-auto -my-1 ml-2 rounded-full border-none bg-white/15 px-2.5 py-1 font-semibold text-white hover:bg-white/25" @click="runAction">
            {{ state.action.label }}
        </button>
    </div>
</template>
