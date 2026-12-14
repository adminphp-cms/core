import type { BadgeTone } from './components/ui/UiBadge.vue'
import { interfaceLocale, t } from './i18n'
import type { Visibility } from './types'

const dateTimeFormatter = new Intl.DateTimeFormat(interfaceLocale, { dateStyle: 'medium', timeStyle: 'short' })
const longDateFormatter = new Intl.DateTimeFormat(interfaceLocale, { weekday: 'long', day: 'numeric', month: 'long' })
const relativeFormatter = new Intl.RelativeTimeFormat(interfaceLocale, { numeric: 'auto' })

const dateFormatter = new Intl.DateTimeFormat(interfaceLocale, { dateStyle: 'medium' })

/** A calendar date (`2026-12-05`), read as a local date so it never shifts by a day. */
export function formatDate(date: string): string {
    const [year, month, day] = date.slice(0, 10).split('-').map(Number)

    return dateFormatter.format(new Date(year, month - 1, day))
}

export function formatDateTime(iso: string): string {
    return dateTimeFormatter.format(new Date(iso))
}

export function formatLongDate(date: Date): string {
    const text = longDateFormatter.format(date)

    return text.charAt(0).toUpperCase() + text.slice(1)
}

/**
 * "à l’instant", "il y a 5 minutes", "hier"… then the full date after a week.
 */
export function formatRelative(iso: string, now: Date = new Date()): string {
    const seconds = Math.round((new Date(iso).getTime() - now.getTime()) / 1000)
    const absolute = Math.abs(seconds)

    if (absolute < 45) {
        return t('common.dates.just_now')
    }

    const steps: [number, Intl.RelativeTimeFormatUnit][] = [
        [60, 'second'],
        [3600, 'minute'],
        [86400, 'hour'],
        [604800, 'day'],
    ]

    for (const [limit, unit] of steps) {
        if (absolute < limit) {
            const size = { second: 1, minute: 60, hour: 3600, day: 86400 }[unit as 'second' | 'minute' | 'hour' | 'day']

            return relativeFormatter.format(Math.round(seconds / size), unit)
        }
    }

    return formatDateTime(iso)
}

/**
 * How long ago a moment was, without "ago": "5 minutes", "2 hours", "3 days".
 */
export function formatDuration(iso: string, now: Date = new Date()): string {
    const seconds = Math.max(0, Math.round((now.getTime() - new Date(iso).getTime()) / 1000))

    if (seconds < 45) {
        return t('common.dates.a_moment')
    }

    const [unit, size]: [string, number] = seconds < 3600 ? ['minute', 60] : seconds < 86400 ? ['hour', 3600] : ['day', 86400]

    return new Intl.NumberFormat(interfaceLocale, { style: 'unit', unit, unitDisplay: 'long' }).format(Math.max(1, Math.round(seconds / size)))
}

export const visibilityBadges: Record<Visibility, { label: string; tone: BadgeTone }> = {
    draft: { label: t('common.visibility.draft'), tone: 'neutral' },
    scheduled: { label: t('common.visibility.scheduled'), tone: 'warning' },
    live: { label: t('common.visibility.live'), tone: 'success' },
    expired: { label: t('common.visibility.expired'), tone: 'danger' },
}

const byteUnits = [t('common.bytes.b'), t('common.bytes.kb'), t('common.bytes.mb'), t('common.bytes.gb')]

export function formatBytes(bytes: number): string {
    let size = bytes
    let unit = 0

    while (size >= 1024 && unit < byteUnits.length - 1) {
        size /= 1024
        unit++
    }

    return `${new Intl.NumberFormat(interfaceLocale, { maximumFractionDigits: unit === 0 ? 0 : 1 }).format(size)} ${byteUnits[unit]}`
}

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('')
}
