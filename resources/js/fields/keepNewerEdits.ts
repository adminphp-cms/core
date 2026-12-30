import type { FormValues } from '../types'

/** The form as it is sent, to tell later which fields were edited while the request ran. */
export function snapshot(values: FormValues): Record<string, string | undefined> {
    return Object.fromEntries(Object.entries(values).map(([name, value]) => [name, JSON.stringify(value)]))
}

/**
 * The saved values to show once the server answered, except in the fields edited since the
 * form was sent: those keep what was typed, which is still to be saved.
 */
export function keepNewerEdits(saved: FormValues, current: FormValues, sent: Record<string, string | undefined>): { values: FormValues; hasNewerEdits: boolean } {
    const editedNames = Object.keys(current).filter((name) => JSON.stringify(current[name]) !== sent[name])

    return {
        values: { ...saved, ...Object.fromEntries(editedNames.map((name) => [name, current[name]])) },
        hasNewerEdits: editedNames.length > 0,
    }
}
