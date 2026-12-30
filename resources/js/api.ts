import { config } from './config'
import type { AccessToken, ActivityEntry, AdminUser, FocalPoint, Media, FormValues, BulkAction, EditLock, Item, ItemPlacement, ItemSummary, ListingMeta, ListingQuery, LoginResponse, ContentReference, ReferencedContent, ManagedUser, PageMeta, ModuleSchema, ModuleSummary, PublishOptions, ResumeEntry, RevisionSummary, SettingsData, TwoFactorSetup, UserValues, ValidationErrors } from './types'

export class ApiError extends Error {
    constructor(
        public readonly status: number,
        message: string,
        public readonly errors: ValidationErrors = {},
    ) {
        super(message)
    }
}

let csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''

let onUnauthorized: () => Promise<boolean> = async () => false

/**
 * Called when the session has expired, to ask the user to log in again. Tells whether they did:
 * the refused request is then sent again.
 */
export function handleUnauthorized(callback: () => Promise<boolean>): void {
    onUnauthorized = callback
}

let onTwoFactorRequired: () => void = () => {}

/** Called when the server refuses a request until the user turns on two-factor authentication. */
export function handleTwoFactorRequired(callback: () => void): void {
    onTwoFactorRequired = callback
}

interface RequestOptions {
    /** Lets the request finish while the page is closing (releasing an edit lock). */
    keepalive?: boolean
    /** A request made without the user asking: it fails at once instead of waiting for a new login. */
    isBackground?: boolean
}

function send(method: string, path: string, body: unknown, options: RequestOptions): Promise<Response> {
    const isForm = body instanceof FormData

    return fetch(`${config.apiUrl}/${path}`, {
        method,
        headers: {
            Accept: 'application/json',
            // A FormData body sets its own multipart boundary.
            ...(isForm ? {} : { 'Content-Type': 'application/json' }),
            'X-CSRF-TOKEN': csrfToken,
        },
        credentials: 'same-origin',
        keepalive: options.keepalive,
        body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    })
}

/** Asks for the CSRF token of the current session: the one of the page expires with its session. */
async function renewCsrfToken(): Promise<void> {
    const response = await send('GET', 'session/token', undefined, {})
    const payload = await response.json().catch(() => ({}))

    if (typeof payload.csrfToken === 'string') {
        csrfToken = payload.csrfToken
    }
}

async function request<T>(method: string, path: string, body?: unknown, options: RequestOptions = {}): Promise<T> {
    // Read now: the form may change while the user logs in again.
    const content = body === undefined || body instanceof FormData ? body : JSON.parse(JSON.stringify(body))

    /** Sends the request, once more with a new token when its own has expired (419). */
    const attempt = async (): Promise<Response> => {
        const response = await send(method, path, content, options)

        if (response.status !== 419 || options.keepalive) {
            return response
        }

        await renewCsrfToken()

        return send(method, path, content, options)
    }

    let response = await attempt()

    if (response.status === 401 && path !== 'session' && !options.keepalive) {
        const login = onUnauthorized()

        if (!options.isBackground && (await login)) {
            response = await attempt()
        }
    }

    const payload = await response.json().catch(() => ({}))

    if (typeof payload.csrfToken === 'string') {
        // The session is regenerated on login and logout, which renews the token.
        csrfToken = payload.csrfToken
    }

    if (response.status === 403 && payload.twoFactorRequired === true && !options.keepalive) {
        onTwoFactorRequired()
    }

    if (!response.ok) {
        throw new ApiError(response.status, payload.message ?? response.statusText, payload.errors ?? {})
    }

    return payload as T
}

export const api = {
    currentUser: () =>
        request<{ data: AdminUser }>('GET', 'session')
            .then((response) => response.data)
            .catch((error: unknown) => {
                if (error instanceof ApiError && error.status === 401) {
                    return null
                }

                throw error
            }),

    login: (credentials: { email: string; password: string; remember: boolean }) =>
        request<LoginResponse>('POST', 'session', credentials),

    /** The code asked after the password, from the application or a recovery code. */
    giveCode: (code: string) => request<{ data: AdminUser }>('POST', 'session/two-factor', { code }).then((response) => response.data),

    logout: () => request<unknown>('DELETE', 'session'),

    forgotPassword: (email: string) => request<{ message: string }>('POST', 'password/forgot', { email }).then((response) => response.message),

    /** Sets the password from a reset or invitation link, which also logs the user in, or asks for a code. */
    resetPassword: (values: { token: string; email: string; password: string; password_confirmation: string; invitation: boolean }) =>
        request<LoginResponse>('POST', 'password/reset', values),

    updateAccount: (values: { name: string; email: string; current_password?: string }) =>
        request<{ data: AdminUser }>('PUT', 'account', values).then((response) => response.data),

    updatePassword: (values: { current_password: string; password: string; password_confirmation: string; revokeTokens: boolean }) =>
        request<{ data: AdminUser }>('PUT', 'account/password', values).then((response) => response.data),

    twoFactor: () => request<{ data: { enabled: boolean; recoveryCodesLeft: number } }>('GET', 'account/two-factor').then((response) => response.data),

    /** Makes a secret for the application, against a code to replace the one in use; nothing changes until confirmTwoFactor(). */
    setUpTwoFactor: (password: string, code?: string) => request<{ data: TwoFactorSetup }>('POST', 'account/two-factor', { current_password: password, code }).then((response) => response.data),

    /** Turns it on with a first code. The only responses holding the recovery codes are this one and the next. */
    confirmTwoFactor: (code: string, revokeTokens: boolean) =>
        request<{ data: { user: AdminUser; recoveryCodes: string[] } }>('PUT', 'account/two-factor', { code, revokeTokens }).then((response) => response.data),

    renewRecoveryCodes: (code: string) =>
        request<{ data: { recoveryCodes: string[] } }>('POST', 'account/two-factor/recovery-codes', { code }).then((response) => response.data.recoveryCodes),

    disableTwoFactor: (password: string, code: string) =>
        request<{ data: AdminUser }>('DELETE', 'account/two-factor', { current_password: password, code }).then((response) => response.data),

    accessTokens: () => request<{ data: AccessToken[] }>('GET', 'account/tokens').then((response) => response.data),

    /** The only response holding the token itself. */
    createAccessToken: (values: { name: string; days: number; canWrite: boolean; code?: string }) =>
        request<{ data: { accessToken: AccessToken; plainTextToken: string } }>('POST', 'account/tokens', values).then((response) => response.data),

    revokeAccessToken: (id: string) => request<unknown>('DELETE', `account/tokens/${id}`),

    settings: () => request<{ data: SettingsData }>('GET', 'settings').then((response) => response.data),

    updateSettings: (values: FormValues) => request<{ data: SettingsData }>('PUT', 'settings', values).then((response) => response.data),

    users: () => request<{ data: ManagedUser[] }>('GET', 'users').then((response) => response.data),

    inviteUser: (values: UserValues) => request<{ data: ManagedUser }>('POST', 'users', values).then((response) => response.data),

    updateUser: (id: string, values: UserValues) => request<{ data: ManagedUser }>('PUT', `users/${id}`, values).then((response) => response.data),

    resendInvitation: (id: string) => request<{ data: ManagedUser }>('POST', `users/${id}/invitation`).then((response) => response.data),

    deactivateUser: (id: string) => request<{ data: ManagedUser }>('POST', `users/${id}/deactivate`).then((response) => response.data),

    /** Turns off the two-factor authentication of a user who lost their phone, with the password of the logged in admin. */
    resetUserTwoFactor: (id: string, password: string) =>
        request<{ data: ManagedUser }>('DELETE', `users/${id}/two-factor`, { current_password: password }).then((response) => response.data),

    activateUser: (id: string) => request<{ data: ManagedUser }>('POST', `users/${id}/activate`).then((response) => response.data),

    /** A page of the library, newest first; `type` keeps only the images or the documents. */
    medias: (search = '', type?: 'image' | 'document', page = 1) => {
        const query = new URLSearchParams({ ...(search ? { search } : {}), ...(type ? { type } : {}), ...(page > 1 ? { page: String(page) } : {}) }).toString()

        return request<{ data: Media[]; meta: PageMeta }>('GET', `medias${query ? `?${query}` : ''}`)
    },

    media: (id: string) => request<{ data: Media }>('GET', `medias/${id}`).then((response) => response.data),

    /** Sets the focal point of an image, or clears it with null. */
    updateMediaFocalPoint: (id: string, focalPoint: FocalPoint | null) =>
        request<{ data: Media }>('PUT', `medias/${id}`, { focal_x: focalPoint?.x ?? null, focal_y: focalPoint?.y ?? null }).then((response) => response.data),

    deleteMedia: (id: string) => request<unknown>('DELETE', `medias/${id}`),

    uploadMedia: (file: File) => {
        const body = new FormData()
        body.append('file', file)

        return request<{ data: Media }>('POST', 'medias', body).then((response) => response.data)
    },

    resume: () => request<{ data: ResumeEntry[] }>('GET', 'resume').then((response) => response.data),
    activity: () => request<{ data: ActivityEntry[] }>('GET', 'activity').then((response) => response.data),

    modules: () => request<{ data: ModuleSummary[] }>('GET', 'modules').then((response) => response.data),

    module: (name: string) => request<{ data: ModuleSchema }>('GET', `modules/${name}`).then((response) => response.data),

    /** A page of the items of a module, for the picker of the Browser fields. */
    items: (module: string, search = '', page = 1) => {
        const query = new URLSearchParams({ ...(search ? { search } : {}), ...(page > 1 ? { page: String(page) } : {}) }).toString()

        return request<{ data: ItemSummary[]; meta: PageMeta }>('GET', `modules/${module}/items${query ? `?${query}` : ''}`)
    },

    /** Names the contents chosen in Browser fields, leaving out the ones that no longer exist. */
    references: (references: ContentReference[]) =>
        request<{ data: ReferencedContent[] }>('GET', `references?${references.map((reference) => `items[]=${encodeURIComponent(`${reference.type}:${reference.id}`)}`).join('&')}`).then(
            (response) => response.data,
        ),

    /** One page of the admin listing of a module. */
    listItems: (module: string, query: ListingQuery) => {
        const params = new URLSearchParams()

        const entries: [string, string | null][] = [
            ['search', query.search.trim() || null],
            ['view', query.view === 'all' ? null : query.view],
            ['sort', query.sort],
            ['page', query.page > 1 ? String(query.page) : null],
            ...Object.entries(query.filters).map(([name, value]): [string, string | null] => [`filters[${name}]`, value || null]),
        ]

        entries.forEach(([name, value]) => {
            if (value !== null) {
                params.set(name, value)
            }
        })

        return request<{ data: ItemSummary[]; meta: ListingMeta }>('GET', `modules/${module}/items${params.size ? `?${params}` : ''}`)
    },

    /** Renders the site's page of an item with the form values, saved or not (no id: a new item). */
    previewItem: (module: string, id: string | undefined, values: FormValues, locale: string) =>
        request<{ data: { html: string } }>('POST', id ? `modules/${module}/items/${id}/preview` : `modules/${module}/preview`, { values, locale }).then((response) => response.data.html),

    /** Takes or renews the edit lock of an item; with `takeOver`, takes it from whoever holds it. */
    lockItem: (module: string, id: string, takeOver = false) =>
        request<{ data: EditLock }>('POST', `modules/${module}/items/${id}/lock`, { takeOver }, { isBackground: !takeOver }).then((response) => response.data),

    /** Releases the edit lock, even while the page is closing. */
    unlockItem: (module: string, id: string) => request<unknown>('DELETE', `modules/${module}/items/${id}/lock`, undefined, { keepalive: true }),

    /** Moves an item to the trash. */
    trashItem: (module: string, id: string) => request<unknown>('DELETE', `modules/${module}/items/${id}`),

    duplicateItem: (module: string, id: string) => request<{ data: Item }>('POST', `modules/${module}/items/${id}/duplicate`).then((response) => response.data),

    /** Applies a listing action to several items; the ones that could not take it are listed in `failed`. */
    bulkItems: (module: string, action: BulkAction, ids: string[]) =>
        request<{ data: { done: number; failed: string[] } }>('POST', `modules/${module}/items/bulk`, { action, ids }).then((response) => response.data),

    /** Saves the order of a sortable module: every item in its new order, parents before their children. */
    reorderItems: (module: string, items: ItemPlacement[]) => request<unknown>('PUT', `modules/${module}/items/order`, { items }),

    item: (module: string, id: string) =>
        request<{ data: Item }>('GET', `modules/${module}/items/${id}`).then((response) => response.data),

    createItem: (module: string, values: FormValues) =>
        request<{ data: Item }>('POST', `modules/${module}/items`, values).then((response) => response.data),

    updateItem: (module: string, id: string, values: FormValues, options: RequestOptions = {}) =>
        request<{ data: Item }>('PUT', `modules/${module}/items/${id}`, values, options).then((response) => response.data),

    publishItem: (module: string, id: string, options: PublishOptions) =>
        request<{ data: Item }>('POST', `modules/${module}/items/${id}/publish`, options).then((response) => response.data),

    unpublishItem: (module: string, id: string) =>
        request<{ data: Item }>('POST', `modules/${module}/items/${id}/unpublish`).then((response) => response.data),

    discardDraft: (module: string, id: string) =>
        request<{ data: Item }>('DELETE', `modules/${module}/items/${id}/draft`).then((response) => response.data),

    revisions: (module: string, id: string) =>
        request<{ data: RevisionSummary[] }>('GET', `modules/${module}/items/${id}/revisions`).then((response) => response.data),

    restoreRevision: (module: string, id: string, revisionId: string) =>
        request<{ data: Item }>('POST', `modules/${module}/items/${id}/revisions/${revisionId}/restore`).then((response) => response.data),
}
