import { ianaCity } from '@/lib/attendance/punch-view';
import type { ReportDay, ReportMark } from '@/types';

const MISSING_END = 'Sin marca de fin';

/**
 * The start of a day of the report that misses its end (ASI-M6), for RH to add it: its last start in force. None for a day
 * with its end, one still going («En curso») or one whose start was voided.
 */
export function openStart(
    day: Pick<ReportDay, 'flags' | 'marks'>,
): ReportMark | null {
    if (!day.flags.includes(MISSING_END)) {
        return null;
    }

    return (day.marks ?? []).findLast((mark) => mark.type === 'start') ?? null;
}

/** The local time the server reads («2026-11-06 06:00»): the day's date, or the next one for a night. */
export function addedEndAt(
    date: string,
    nextDay: boolean,
    time: string,
): string {
    return `${nextDay ? nextDate(date) : date} ${time}`;
}

/** The date after a local date (Y-m-d). */
export function nextDate(date: string): string {
    const [year = 0, month = 1, day = 1] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day + 1))
        .toISOString()
        .slice(0, 10);
}

/** The city of the zone a day of the report was read in («UTC−06:00 · America/Mexico_City»); null with none. */
export function zoneCity(timezone: string): string | null {
    const zone = timezone.split(' · ').at(-1) ?? '';

    return zone === '' ? null : ianaCity(zone);
}
