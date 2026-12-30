import { onBeforeUnmount, ref, type Ref } from 'vue'

/** Whether the screen matches a media query, kept up to date while the component lives. */
export function useMediaQuery(query: string): Ref<boolean> {
    const mediaQuery = window.matchMedia(query)
    const matches = ref(mediaQuery.matches)
    const onChange = (event: MediaQueryListEvent): void => {
        matches.value = event.matches
    }

    mediaQuery.addEventListener('change', onChange)
    onBeforeUnmount(() => mediaQuery.removeEventListener('change', onChange))

    return matches
}

/** Under the `md` breakpoint of theme.css. */
export const NARROW_SCREEN = '(max-width: 759.98px)'
