/** The start agreed of a day of the person in words (board Persona), begun at their center or on a visit (criterio 2.6). */

import { clock } from '@/lib/attendance/day-track';
import type { PersonDay } from '@/types';

/** «09:00 en Oficinas Tijuana»: the start agreed of a day begun on a visit to a center on another clock; null otherwise. */
export function visitStartSaid(day: PersonDay): string | null {
    return day.visitStart == null || day.scheduledStart === null
        ? null
        : `${clock(day.scheduledStart)} en ${day.visitStart.center}`;
}

/** «Entra 08:00» for a day with an agreed start, «Entra 09:00 en Oficinas Tijuana» begun on a visit; nothing otherwise. */
export function plannedStart(day: PersonDay): string | null {
    const said = visitStartSaid(day);

    if (said !== null) {
        return `Entra ${said}`;
    }

    return day.scheduledStart === null
        ? null
        : `Entra ${clock(day.scheduledStart)}`;
}
