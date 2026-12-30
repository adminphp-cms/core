import { nextTick } from 'vue'
import type { Router } from 'vue-router'

/**
 * Cross-fades from one page to the next with the View Transitions API, where the browser
 * has it. A change of query (search, filters, sort) stays on its page, so it is left alone.
 */
export function animatePageChanges(router: Router): void {
    let showNewPage: (() => void) | null = null

    router.beforeResolve((to, from) => {
        const isReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches

        if (from.matched.length === 0 || to.path === from.path || isReduced || !document.startViewTransition) {
            return
        }

        return new Promise<void>((leave) => {
            const transition = document.startViewTransition(() => {
                const isShown = new Promise<void>((resolve) => (showNewPage = resolve))
                leave()

                return isShown
            })
            // Skipped when the tab is hidden or another page change starts: the page is shown all the same.
            transition.ready.catch(() => {})
            transition.finished.catch(() => {})
        })
    })

    // Also called when the navigation fails or is replaced, so the screen never stays frozen.
    router.afterEach(async () => {
        await nextTick()
        showNewPage?.()
        showNewPage = null
    })
}
