import type { FieldSchema } from '../types'

/**
 * Whether a field shows among the values of its form, block or repeater row: fields declared
 * with visibleWhen(), visibleWhenFilled() or visibleWhenEmpty() depend on another one. The same
 * checks run on the server, which leaves hidden fields out of validation.
 */
export function isFieldVisible(field: FieldSchema, values: Record<string, unknown>): boolean {
    const condition = field.visibleWhen

    if (!condition) {
        return true
    }

    const value = values[condition.field]

    switch (condition.operator) {
        case 'filled':
            return isFilled(value)
        case 'empty':
            return !isFilled(value)
        case 'in':
            return matchesAny(value, condition.values)
    }
}

/** Anything but blanks and false: a text, an item of a list, a text in one of the locales. */
function isFilled(value: unknown): boolean {
    if (Array.isArray(value)) {
        return value.some(isFilled)
    }

    if (value !== null && typeof value === 'object') {
        return Object.values(value).some(isFilled)
    }

    return value !== false && value !== null && value !== undefined && String(value).trim() !== ''
}

/** Compared as text, so "2" matches 2 and true matches "1"; a list matches by any of its items. */
function matchesAny(value: unknown, expected: unknown[]): boolean {
    // An unset toggle counts as false.
    const normalize = (item: unknown): string | null =>
        item === null || item === undefined
            ? '0'
            : typeof item === 'boolean'
              ? item
                  ? '1'
                  : '0'
              : typeof item === 'string' || typeof item === 'number'
                ? String(item)
                : null

    const candidates = (Array.isArray(value) ? value : [value]).map(normalize).filter((item): item is string => item !== null)
    const wanted = expected.filter((item) => item !== null && item !== undefined).map(normalize)

    return candidates.some((candidate) => wanted.includes(candidate))
}
