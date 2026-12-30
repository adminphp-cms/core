import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '../api'
import type { AdminUser } from '../types'

/**
 * The logged in admin user. `isLoaded` tells whether the session was checked yet.
 */
export const useSessionStore = defineStore('session', () => {
    const user = ref<AdminUser | null>(null)
    const isLoaded = ref(false)

    /** Whether nothing but the page turning on two-factor authentication is within reach. */
    const mustTurnOnTwoFactor = computed(() => user.value !== null && user.value.requiresTwoFactor && !user.value.hasTwoFactor)

    /** Whether the password is asked again over the current page, its session having expired. */
    const isExpired = ref(false)
    let resolveExpired: (isLoggedIn: boolean) => void = () => {}
    let expired: Promise<boolean> | null = null

    /** Asks the user to log in again; every request refused meanwhile waits for the same answer. */
    function askToLogInAgain(): Promise<boolean> {
        isExpired.value = true
        expired ??= new Promise((resolve) => (resolveExpired = resolve))

        return expired
    }

    /** Ends that question: the user logged in again, or gave up. */
    function resume(isLoggedIn: boolean): void {
        isExpired.value = false
        expired = null
        resolveExpired(isLoggedIn)
    }

    async function load(): Promise<void> {
        user.value = await api.currentUser()
        isLoaded.value = true
    }

    /** Tells whether the user is logged in; if not, the code of their two-factor authentication comes next. */
    async function login(email: string, password: string, remember: boolean): Promise<boolean> {
        const response = await api.login({ email, password, remember })

        if (response.twoFactor) {
            return false
        }

        user.value = response.data

        return true
    }

    async function giveCode(code: string): Promise<void> {
        user.value = await api.giveCode(code)
    }

    async function logout(): Promise<void> {
        await api.logout()
        forget()
    }

    /**
     * Uses the user the server just logged in, e.g. after choosing a password.
     */
    function set(loggedInUser: AdminUser): void {
        user.value = loggedInUser
    }

    /**
     * Drops the user locally, e.g. when the server says the session has expired.
     */
    function forget(): void {
        user.value = null
    }

    return { user, isLoaded, mustTurnOnTwoFactor, isExpired, askToLogInAgain, resume, load, login, giveCode, logout, set, forget }
})
