import { clockNow } from '@/lib/attendance/correction';
import { markName } from '@/lib/attendance/next-step';
import type { PunchToday } from '@/lib/attendance/punch';
import { duration } from '@/lib/attendance/week-text';

/** «Buenos días» until noon, «Buenas tardes» until 7 p.m., then «Buenas noches»; `hour` is the company's, 0 to 23. */
export function greeting(hour: number): string {
    if (hour < 12) {
        return 'Buenos días';
    }

    return hour < 19 ? 'Buenas tardes' : 'Buenas noches';
}

/** «Buenos días, Ana»: the person the screen knows, at the hour of `timezone` by the server's `now`; null for nobody. */
export function hello(
    person: { name: string } | null,
    now: number,
    timezone: string,
): string | null {
    const hour = Number(clockNow(new Date(now), timezone).time.slice(0, 2));

    return person === null
        ? null
        : `${greeting(hour)}, ${firstName(person.name)}`;
}

type DayMark = { type: string; time: string };

export type DayStatus = {
    kind: 'ready' | 'working' | 'break' | 'done';
    title: string;
    /** The line under the state, from the marks or the schedule; null when the screen knows neither (board 2). */
    text: string | null;
};

/**
 * Whether the page offers the QR reader: the company's policy says which marks ask for the code (`qrTypes`), and the person
 * needs it when one of the marks that may come next is among them. Nobody known, or no policy told: it is offered.
 */
export function needsQr(
    qrTypes: readonly string[] | null,
    next: readonly string[] | null,
): boolean {
    if (qrTypes === null || next === null) {
        return true;
    }

    return next.some((step) => qrTypes.includes(step));
}

/** Whether the next steps ask for the code (the hint under the buttons says so); null while the policy or the person is not known. */
export function nextAsksQr(
    qrTypes: readonly string[] | null,
    next: readonly string[] | null,
): boolean | null {
    return qrTypes === null || next === null ? null : needsQr(qrTypes, next);
}

/**
 * Whether tapping this mark first reads the screen's code: the policy asks for it on this type (`qrTypes`) and no code is in
 * hand yet. The code then travels with the mark, and the key comes after. Where the policy is not known (nobody known), the
 * server says when one is missing.
 */
export function needsScanFirst(
    qrTypes: readonly string[] | null,
    type: string,
    hasCode: boolean,
): boolean {
    return qrTypes !== null && !hasCode && qrTypes.includes(type);
}

/** A title or degree some people write before their name: «Ing.», «Lic.», «Dr.», «Dra.», «Mtro.», «Mtra.», «C.P.». */
const TITLE = /^(ing|lic|dr|dra|mtro|mtra|c\.p)\.?$/i;

/**
 * The first word of the name that is not a title: «Ana López» is greeted as «Ana», «Ing. Carlos Ruiz» as «Carlos». A name
 * that is only a title stays as it is: the greeting is never empty.
 */
export function firstName(name: string): string {
    const words = name.trim().split(/\s+/);

    return words.find((word) => !TITLE.test(word)) ?? words[0] ?? '';
}

/** The schedule of today of the person of the session: «Su jornada: 8 h desde las 09:00». */
type TodaySchedule = NonNullable<PunchToday['schedule']>;

const READY = { kind: 'ready', title: 'Listo para su entrada' } as const;

/** «Su jornada: 8 h desde las 09:00»; null with no schedule today. */
function scheduleLine(schedule: TodaySchedule | null | undefined) {
    if (schedule === null || schedule === undefined) {
        return null;
    }

    const from =
        schedule.startsAt === null ? '' : ` desde las ${schedule.startsAt}`;

    return `Su jornada: ${duration(schedule.minutes)}${from}`;
}

/**
 * Where the person's day stands, in a title and a line (boards 1 and 2). From their marks when the server gave them (right after a
 * mark, or to the person of the session), with the schedule of today before the start; from what may come next otherwise, with no
 * line and never from marks: whoever marked before in this browser may not be who taps now. A start that would be a return
 * (`returning`, the server's) is a day ended.
 */
export function dayStatus(
    next: readonly string[],
    marks: readonly DayMark[] | null,
    day: { returning?: boolean; schedule?: TodaySchedule | null } = {},
): DayStatus {
    if (marks === null) {
        return fromNext(next, day.returning ?? false);
    }

    const last = marks.at(-1);

    if (last === undefined) {
        return { ...READY, text: scheduleLine(day.schedule) };
    }

    return fromMarks(marks, last);
}

/** Where a day with marks stands, from its last one; a day ended says from its first start to its end. */
function fromMarks(marks: readonly DayMark[], last: DayMark): DayStatus {
    const first = marks.find((mark) => mark.type === 'start') ?? last;
    const byType: Record<string, DayStatus> = {
        start: {
            kind: 'working',
            title: 'Está trabajando',
            text: `Entró a las ${last.time}`,
        },
        break_start: {
            kind: 'break',
            title: 'En la comida',
            text: `Desde las ${last.time}`,
        },
        break_end: {
            kind: 'working',
            title: 'Está trabajando',
            text: `Regresó a las ${last.time}`,
        },
    };

    return (
        byType[last.type] ?? {
            kind: 'done',
            title: 'Jornada terminada',
            text: `${first.time} a ${last.time}`,
        }
    );
}

function fromNext(next: readonly string[], returning: boolean): DayStatus {
    if (returning) {
        return { kind: 'done', title: 'Jornada terminada', text: null };
    }

    if (next[0] === 'break_end') {
        return { kind: 'break', title: 'En la comida', text: null };
    }

    return next[0] === 'start'
        ? { ...READY, text: null }
        : { kind: 'working', title: 'Está trabajando', text: null };
}

const DONE: Record<string, string> = {
    start: 'Entrada registrada',
    break_start: 'Salida a comer registrada',
    break_end: 'Regreso de comer registrado',
    end: 'Salida registrada',
};

/** What the screen says of the mark just taken: «Entrada registrada». */
export function doneTitle(type: string): string {
    return DONE[type] ?? `${markName(type)} registrada`;
}

const HOW: Record<string, string> = {
    strong: 'Con QR y ubicación',
    medium: 'Con QR o ubicación',
    basic: 'Con su llave',
    corrected: 'Corregida por RH',
};

/** In a field center there is no QR nor zone to prove: the position does. */
const FIELD_HOW: Record<string, string> = {
    strong: 'En campo, con su ubicación',
    medium: 'En campo, sin ubicación precisa',
};

/** Made without a connection: a QR proves it was not before it; with none, the time is the person's word within what the server checks. */
const OFFLINE_HOW: Record<string, string> = {
    medium: 'Sin conexión, no antes del QR del centro',
    basic: 'Sin conexión, hora declarada',
};

const HOW_BY_FLAG: Record<string, Record<string, string>> = {
    field: FIELD_HOW,
    offline: OFFLINE_HOW,
};

/**
 * How the mark was taken, in words and without a measure (the dots are for the authority's report); said for the field
 * or for a mark made without a connection when its flag is «field» or «offline». Null when the server named no level or
 * one the screen does not say.
 */
export function markHow(
    level: string | null,
    flag: string | null = null,
): string | null {
    return (HOW_BY_FLAG[flag ?? ''] ?? HOW)[level ?? ''] ?? null;
}

/** The city that names each zone of Mexico (Tenancy's MexicanTimezones); another zone by its own last part. */
const CITIES: Record<string, string> = {
    'America/Bahia_Banderas': 'Bahía de Banderas',
    'America/Cancun': 'Cancún',
    'America/Chihuahua': 'Chihuahua',
    'America/Ciudad_Juarez': 'Ciudad Juárez',
    'America/Hermosillo': 'Hermosillo',
    'America/Matamoros': 'Matamoros',
    'America/Mazatlan': 'Mazatlán',
    'America/Merida': 'Mérida',
    'America/Mexico_City': 'Ciudad de México',
    'America/Monterrey': 'Monterrey',
    'America/Ojinaga': 'Ojinaga',
    'America/Tijuana': 'Tijuana',
};

/** The time of a mark, with whose hour it is when it was taken in a zone that is not the person's center's. */
export function markClock(mark: { time: string; clock?: string }): string {
    if (mark.clock === undefined) {
        return mark.time;
    }

    return `${mark.time} · hora de ${ianaCity(mark.clock)}`;
}

/** The city that names a zone («America/Mexico_City» is «Ciudad de México»). */
export function ianaCity(zone: string): string {
    return (
        CITIES[zone] ?? (zone.split('/').at(-1) ?? zone).replaceAll('_', ' ')
    );
}

/** How far the phone's clock is from the server's, in milliseconds: the page adds it to show the server's time. */
export function clockOffset(server: number, device: number): number {
    return server - device;
}
