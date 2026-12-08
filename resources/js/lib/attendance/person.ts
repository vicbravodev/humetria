/**
 * The words and the shapes of RH's page of one person (board Persona): each day as la línea del día, how many of its marks
 * read the code and fell in the zone, each mark's evidence in words, the rest days folded into one row, and what is left
 * to resolve. Nothing here draws.
 */

import type { TrackDay, TrackMarkKind } from '@/lib/attendance/day-track';
import { markName } from '@/lib/attendance/next-step';
import { visitStartSaid } from '@/lib/attendance/person-start';
import { nextDate } from '@/lib/attendance/report-add-end';
import { absenceLabel, dayTitle } from '@/lib/attendance/week-text';
export { plannedStart } from '@/lib/attendance/person-start';

import type {
    MarkKey,
    MarkPlace,
    MarkQr,
    PersonDay,
    PersonMark,
    ReportMark,
} from '@/types';

const DAY_MINUTES = 24 * 60;
const TWELVE_HOURS = 12 * 60;

const minutesOf = (time: string): number => {
    const [hours = 0, minutes = 0] = time.split(':').map(Number);

    return hours * 60 + minutes;
};

const kindOf = (mark: PersonMark): TrackMarkKind => {
    if (mark.corrected) {
        return 'correction';
    }

    return mark.offline ? 'offline' : 'online';
};

/**
 * A day of the person as la línea del día: still running when its last mark is not an end and nothing is missing. Begun on a
 * visit to a center on another clock, its start agreed is drawn where it falls at the base's clock and said at the visited one.
 */
export function personTrack(day: PersonDay): TrackDay {
    const last = day.marks.at(-1);
    const said = visitStartSaid(day);

    return {
        marks: day.marks.map((mark) => ({
            at: minutesOf(mark.time) + (mark.nextDay ? DAY_MINUTES : 0),
            kind: kindOf(mark),
            // On a visit the table under the line names the center: the line keeps its labels short.
            label: markName(mark.type),
            type: mark.type,
        })),
        scheduledStart:
            day.visitStart == null ? day.scheduledStart : day.visitStart.at,
        ...(said === null ? {} : { scheduledSaid: said }),
        tolerance: day.tolerance,
        overtimeMinutes: day.overtimeMinutes,
        overTwelve: day.workedMinutes > TWELVE_HOURS,
        open:
            last !== undefined && last.type !== 'end' && !day.missingEnd
                ? 'running'
                : null,
    };
}

/** How many of a set of marks answered one question of evidence, out of how many it was asked of. */
export type Tally = {
    met: number;
    of: number;
    /** Nothing to count: no mark was asked for it, the place is not a zone (field, remote, the center's tablet), or it was erased (7.2). */
    state?: 'not_required' | 'field' | 'remote' | 'erased' | 'kiosk';
};

const ZONED = new Set([
    'in_zone',
    'out_of_zone',
    'no_zones',
    'unlocated',
    'away',
]);

/** What a tally reads of a mark: the person's page and the report send both, never the point. */
type Evidenced = Partial<Pick<PersonMark, 'qr' | 'location'>>;

/** «Código 3 de 4»: of the marks that could read the center's code, how many did. */
export function qrTally(marks: readonly Evidenced[]): Tally {
    const asked = marks.filter(
        (mark) => mark.qr === 'read' || mark.qr === 'without',
    );
    const met = asked.filter((mark) => mark.qr === 'read').length;

    return asked.length === 0
        ? { met, of: 0, state: 'not_required' }
        : { met, of: asked.length };
}

/** «En zona 4 de 4»: of the marks measured against the zones, how many fell in one; field and remote say so instead. */
export function zoneTally(marks: readonly Evidenced[]): Tally {
    const measured = marks.filter((mark) => ZONED.has(mark.location ?? ''));
    const met = measured.filter((mark) => mark.location === 'in_zone').length;

    if (measured.length > 0) {
        return { met, of: measured.length };
    }

    if (marks.some((mark) => mark.location === 'field')) {
        return { met, of: 0, state: 'field' };
    }

    if (marks.some((mark) => mark.location === 'remote')) {
        return { met, of: 0, state: 'remote' };
    }

    if (marks.some((mark) => mark.location === 'kiosk')) {
        return { met, of: 0, state: 'kiosk' };
    }

    // A position never taken (`not_asked`) or erased at the end of the retention is never one out of a zone.
    return marks.some((mark) => mark.location === 'erased')
        ? { met, of: 0, state: 'erased' }
        : { met, of: 0, state: 'not_required' };
}

const QR: Record<MarkQr, string> = {
    read: 'Leyó el código',
    without: 'Sin código',
    not_asked: 'No se pide',
};

const PLACE: Record<MarkPlace, string> = {
    in_zone: 'Dentro de la zona',
    out_of_zone: 'Fuera de la zona',
    no_zones: 'Sin zonas con qué comparar',
    unlocated: 'Sin ubicación',
    not_asked: 'No se pide',
    erased: 'Borrada al cumplir el plazo',
    field: 'En campo',
    remote: 'Trabajo a distancia',
    away: 'En otro centro',
    kiosk: 'Tableta del centro',
};

const KEY: Record<MarkKey, string> = {
    passkey: 'Su llave de acceso',
    device_key: 'La llave del teléfono (plan B)',
    app_key: 'La llave de la app en su teléfono',
    badge: 'Su gafete y su PIN',
};

/** The code, the place and the key of a mark in words; a mark RH made says «—» for the three. */
export function markEvidence(mark: PersonMark): {
    qr: string;
    place: string;
    key: string;
} {
    const place = mark.location === null ? '—' : PLACE[mark.location];

    return {
        qr: mark.qr === null ? '—' : QR[mark.qr],
        place:
            mark.location === 'in_zone' && typeof mark.zone === 'string'
                ? `Dentro de ${mark.zone}`
                : place,
        key: mark.key === null ? '—' : KEY[mark.key],
    };
}

/** «De visita en Oficinas Tijuana»: a mark taken at a center enabled for the person; it informs, never warns (criterio 6.1). */
export function markVisit(mark: PersonMark): string | null {
    return mark.visit === undefined ? null : `De visita en ${mark.visit}`;
}

/**
 * «a 12 m del centro de la zona · precisión de 8 m»: Geofence measures to the zone's center, inside it or out. Only for
 * whoever manages the registro, and only of a mark that has them.
 */
export function markMeters(mark: PersonMark): string | null {
    const parts = [
        typeof mark.meters === 'number'
            ? `a ${mark.meters} m del centro de la zona`
            : '',
        typeof mark.accuracy === 'number'
            ? `precisión de ${mark.accuracy} m`
            : '',
    ].filter((part) => part !== '');

    return parts.length === 0 ? null : parts.join(' · ');
}

const REVIEW: Record<string, string> = {
    pending: 'Sin conexión · por verificar',
    verified: 'Sin conexión · verificada por RH',
    incorrect: 'Sin conexión · RH dijo que es incorrecta',
};

/** Where a mark stands: corrected by RH with why, made without a connection and its review, or nothing to say. */
export function markState(mark: PersonMark): { text: string; warn: boolean } {
    if (mark.corrected) {
        return {
            text: `Corregida por RH${mark.reason === null ? '' : ` · motivo: ${mark.reason}`}`,
            warn: false,
        };
    }

    if (mark.review !== null) {
        return {
            text: REVIEW[mark.review] ?? 'Sin conexión',
            warn: mark.review !== 'verified',
        };
    }

    return { text: 'Completa', warn: false };
}

/** A row of the table of days: a day, or the rest days without marks folded into one. */
export type DayRow =
    | { kind: 'day'; day: PersonDay }
    | { kind: 'rest'; days: PersonDay[] };

const folds = (day: PersonDay): boolean =>
    day.restDay && day.marks.length === 0 && (day.absence ?? null) === null;

/** The week's days in order, the rest days with no marks (nor a correction asked) together at the end. */
export function dayRows(
    days: readonly PersonDay[],
    asked: readonly string[] = [],
): DayRow[] {
    const folded = (day: PersonDay) => folds(day) && !asked.includes(day.date);
    const rest = days.filter(folded);
    const rows: DayRow[] = days
        .filter((day) => !folded(day))
        .map((day) => ({ kind: 'day', day }));

    return rest.length === 0 ? rows : [...rows, { kind: 'rest', days: rest }];
}

/** «Sábado y domingo», «Domingo», «Miércoles, sábado y domingo». */
export function restLabel(days: readonly PersonDay[]): string {
    const names = days.map((day) => dayTitle(day.date).split(' ')[0] ?? '');
    const last = names.pop() ?? '';
    const joined =
        names.length === 0
            ? last
            : `${names.join(', ')} y ${last.toLowerCase()}`;

    return joined.charAt(0).toUpperCase() + joined.slice(1).toLowerCase();
}

/** «07:58 – 16:40», «08:12 – sin salida», or «Sin marcas». */
export function dayRange(day: PersonDay): string {
    const first = day.marks[0];
    const last = day.marks.at(-1);

    if (first === undefined || last === undefined) {
        return 'Sin marcas';
    }

    if (day.missingEnd) {
        return `${first.time} – sin salida`;
    }

    return last.type === 'end'
        ? `${first.time} – ${last.time}${last.nextDay ? ' (día siguiente)' : ''}`
        : `${first.time} – en curso`;
}

/** The marks of a day with the date each fell on: what RH's correction of one of them asks. */
export function dayMarks(day: PersonDay): ReportMark[] {
    return day.marks.map((mark) => ({
        id: mark.id,
        type: mark.type,
        date: mark.nextDay ? nextDate(day.date) : day.date,
        time: mark.time,
    }));
}

/** What goes under a day's range: the end it misses, how late it started, or that the person was away. */
export function dayNote(day: PersonDay): { text: string; warn: boolean } {
    if (day.missingEnd) {
        return { text: 'Sin salida', warn: true };
    }

    if ((day.lateMinutes ?? 0) > 0) {
        return { text: `${day.lateMinutes ?? 0} min tarde`, warn: true };
    }

    return { text: absenceLabel(day.absence ?? null) ?? '', warn: false };
}

/**
 * The columns of a day of the week from 1024 px: day, start – end, la línea del día and hours; its evidence apart from 1280 px.
 * Narrower (a tablet beside the menu too), each day is a card, its range under its name.
 */
export const PERSON_DAY_GRID =
    'lg:grid-cols-[7rem_9rem_minmax(0,1fr)_7rem] xl:grid-cols-[7rem_9rem_minmax(0,1fr)_7rem_9rem]';
