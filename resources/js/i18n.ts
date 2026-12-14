import { config } from './config'
import type { TranslationTree } from './types'

/**
 * Lines of the admin interface, read from the package's lang files
 * (`lang/{locale}/{group}.php`) and sent with the page. They follow Laravel's
 * syntax: `:name` placeholders and `one|many` choices.
 */

export type TranslationReplacements = Record<string, string | number>

export const interfaceLocale: string = config.locale

const pluralRules = new Intl.PluralRules(interfaceLocale)

function findLine(key: string): string | undefined {
    let node: string | TranslationTree | undefined = config.translations

    for (const segment of key.split('.')) {
        if (node === undefined || typeof node === 'string') {
            return undefined
        }

        node = node[segment]
    }

    return typeof node === 'string' ? node : undefined
}

function replacePlaceholders(line: string, replace: TranslationReplacements): string {
    // Longest names first, so `:countAll` is not taken for `:count`.
    const names = Object.keys(replace).sort((first, second) => second.length - first.length)

    return names.reduce((text, name) => {
        const value = String(replace[name])
        const capitalized = value.charAt(0).toUpperCase() + value.slice(1)

        return text
            .replaceAll(`:${name.toUpperCase()}`, value.toUpperCase())
            .replaceAll(`:${name.charAt(0).toUpperCase()}${name.slice(1)}`, capitalized)
            .replaceAll(`:${name}`, value)
    }, line)
}

/** Whether `{0}`, `{1,2}`, `[2,*]` or `[*,5]` covers the count. */
function matchesCondition(condition: string, count: number): boolean {
    if (condition.startsWith('{')) {
        return condition
            .slice(1, -1)
            .split(',')
            .some((value) => Number(value.trim()) === count)
    }

    const [from, to] = condition.slice(1, -1).split(',').map((value) => value.trim())

    return (from === '*' || count >= Number(from)) && (to === '*' || count <= Number(to))
}

function chooseSegment(line: string, count: number): string {
    const segments = line.split('|')
    const conditionPattern = /^\s*([{[][^\]}]*[\]}])\s*/

    for (const segment of segments) {
        const match = segment.match(conditionPattern)

        if (match && matchesCondition(match[1], count)) {
            return segment.slice(match[0].length)
        }
    }

    const plainSegments = segments.map((segment) => segment.replace(conditionPattern, ''))

    if (plainSegments.length === 1) {
        return plainSegments[0]
    }

    return pluralRules.select(count) === 'one' ? plainSegments[0] : plainSegments[1]
}

/**
 * The line of `group.key` (`form.save`) with its placeholders filled in.
 * An unknown key is shown as is, so a missing line is easy to spot.
 */
export function t(key: string, replace: TranslationReplacements = {}): string {
    const line = findLine(key)

    if (line === undefined) {
        if (import.meta.env.DEV) {
            console.warn(`[AdminPhp] Missing translation: ${key}`)
        }

        return key
    }

    return replacePlaceholders(line, replace)
}

/**
 * The line of `key` for the number `count`: `un fichier|:count fichiers`,
 * or with explicit ranges `{0} Aucun fichier|{1} Un fichier|[2,*] :count fichiers`.
 */
export function tc(key: string, count: number, replace: TranslationReplacements = {}): string {
    const line = findLine(key)

    if (line === undefined) {
        return t(key, replace)
    }

    return replacePlaceholders(chooseSegment(line, count), { count, ...replace })
}
