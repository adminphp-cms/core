import { onBeforeUnmount, watch, type Ref } from 'vue'

/** Pause in the typing after which the changes are saved. */
const IDLE_DELAY = 2500
/** Longest time changes wait while the typing goes on, and before a failed save is tried again. */
const MAX_DELAY = 30000

/**
 * Saves by itself once the user pauses. `save` tells whether it went through: when it did not
 * (connection lost, say) it is tried again later.
 */
export function useAutosave(changes: Ref<unknown>, canSave: () => boolean, save: () => Promise<boolean>) {
    let timer: ReturnType<typeof setTimeout> | undefined
    let waitingSince: number | null = null
    let running: Promise<void> | null = null

    function schedule(delay: number): void {
        clearTimeout(timer)
        timer = setTimeout(run, delay)
    }

    async function run(): Promise<void> {
        if (running || !canSave()) {
            return
        }

        waitingSince = null
        let isSaved = false

        running = save()
            .then((result) => {
                isSaved = result
            })
            .finally(() => (running = null))
        await running

        if (!isSaved) {
            schedule(MAX_DELAY)
        } else if (canSave()) {
            schedule(IDLE_DELAY)
        }
    }

    watch(
        changes,
        () => {
            waitingSince ??= Date.now()
            schedule(Math.max(0, Math.min(IDLE_DELAY, waitingSince + MAX_DELAY - Date.now())))
        },
        { deep: true },
    )

    onBeforeUnmount(() => clearTimeout(timer))

    /** Waits for the save in progress, so another action does not cross it. */
    async function settle(): Promise<void> {
        clearTimeout(timer)
        await running
    }

    return { settle }
}
