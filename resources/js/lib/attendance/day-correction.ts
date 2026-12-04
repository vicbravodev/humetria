/**
 * «Corregir este día» on the portal: the person's day as rows of marks, what of it they change, how it would read and why
 * it cannot be sent. Said before signing; the server decides.
 */
import type { DayChange, WeekRequest } from '@/lib/attendance/correction';
import { contracted, minutesOf } from '@/lib/attendance/correction-day';
import {
    daySpan,
    misfitIndex,
    workedMinutes,
} from '@/lib/attendance/day-sequence';
import type { DayPoint } from '@/lib/attendance/day-sequence';
import { isMarkType, markName } from '@/lib/attendance/next-step';
import type { MarkType } from '@/lib/attendance/next-step';
import { duration } from '@/lib/attendance/week-text';

export type SheetRow = {
    key: string;
    /** The mark of the record it corrects; null for one that is missing. */
    markId: string | null;
    type: MarkType;
    /** The hour in the record; null for a mark that is added. */
    registered: string | null;
    /** The hour already asked and waiting for RH: the row is locked. */
    asked: string | null;
    /** HH:MM in the field. */
    time: string;
    nextDay: boolean;
    /** The record has the mark on the day after. */
    recordedNextDay?: true;
};

export type SheetDay = {
    date: string;
    marks: readonly {
        id: string;
        type: string;
        time: string;
        nextDay: boolean;
    }[];
};

type Point = DayPoint & { row: SheetRow };

const DAY = 24 * 60;
const HOUR = /^([01]\d|2[0-3]):[0-5]\d$/u;

const NEXT_DAY: Pick<SheetRow, 'recordedNextDay'> = { recordedNextDay: true };

const typed = (type: string): MarkType => (isMarkType(type) ? type : 'start');

/** The marks of the day, those with a request waiting locked, and after them the ones asked to be added. */
export function sheetRows(
    day: SheetDay,
    requests: readonly WeekRequest[],
): SheetRow[] {
    const waiting = requests.filter((request) => request.status === 'pending');
    const later = (request: WeekRequest): boolean => request.date > day.date;
    const marks = day.marks.map((mark): SheetRow => {
        const request = waiting.find((one) => one.markId === mark.id);

        return {
            key: mark.id,
            markId: mark.id,
            type: typed(mark.type),
            registered: mark.time,
            asked: request?.time ?? null,
            time: request?.time ?? mark.time,
            nextDay: request === undefined ? mark.nextDay : later(request),
            ...(mark.nextDay ? NEXT_DAY : {}),
        };
    });
    const added = waiting
        .filter((one) => one.markId === null && one.day === day.date)
        .map((one): SheetRow => ({
            key: one.id,
            markId: null,
            type: typed(one.type),
            registered: null,
            asked: one.time,
            time: one.time,
            nextDay: later(one),
        }));

    return [...marks, ...added];
}

const NEXT: Record<MarkType, MarkType> = {
    start: 'end',
    break_start: 'break_end',
    break_end: 'end',
    end: 'start',
};

/** A row for a mark the person forgot, of the type that would follow the day's last one. */
export function addedRow(
    rows: readonly SheetRow[],
    key: string,
    time = '',
): SheetRow {
    const last = rows.at(-1);

    return {
        key,
        markId: null,
        type: last === undefined ? 'start' : NEXT[last.type],
        registered: null,
        asked: null,
        time,
        nextDay: false,
    };
}

const changed = (row: SheetRow): boolean => {
    if (row.asked !== null) {
        return false;
    }

    return row.markId === null
        ? row.time !== ''
        : row.time !== row.registered ||
              row.nextDay !== (row.recordedNextDay === true);
};

export function dayChanges(rows: readonly SheetRow[]): DayChange[] {
    return rows.filter(changed).map(({ markId, type, time, nextDay }) => ({
        markId,
        type,
        time,
        nextDay,
    }));
}

/** The rows with an hour, in order of time. */
function pointsOf(rows: readonly SheetRow[]): Point[] {
    return rows
        .filter((row) => HOUR.test(row.time))
        .map((row) => ({
            type: row.type,
            at:
                minutesOf(`2000-01-01 ${row.time}`, '2000-01-01') +
                (row.nextDay ? DAY : 0),
            row,
        }))
        .sort((a, b) => a.at - b.at);
}

const of = (type: string): string => markName(type).toLowerCase();

const article = (type: string): string => (type === 'break_end' ? 'el' : 'la');

const named = (point: Point): string =>
    `${article(point.type)} ${of(point.type)} (${point.row.time})`;

/** A morning hour that, read as the evening, puts the day in order: «Las 6:58 de la tarde son las 18:58.» */
function evening(point: Point, points: readonly Point[]): string {
    const [hours = '', minutes = ''] = point.row.time.split(':');
    const hour = Number(hours);

    if (hour < 1 || hour >= 12) {
        return '';
    }

    const later = points
        .map((one) => (one === point ? { ...one, at: one.at + 12 * 60 } : one))
        .sort((a, b) => a.at - b.at);

    return misfitIndex(later) === null
        ? ` Las ${hour}:${minutes} de la tarde son las ${hour + 12}:${minutes}.`
        : '';
}

/** The first mark of the record whose hour falls before the one it follows in the list. */
function backwards(
    points: readonly Point[],
    rows: readonly SheetRow[],
): string | null {
    const recorded = rows.flatMap((row) =>
        row.markId === null ? [] : points.filter((point) => point.row === row),
    );
    const place = recorded.findIndex(
        (point, index) => point.at < (recorded[index - 1]?.at ?? 0),
    );
    const point = recorded[place];
    const before = recorded[place - 1];

    if (point === undefined || before === undefined) {
        return null;
    }

    const happened = point.type === 'end' ? 'salió' : 'fue';

    return `Su ${of(point.type)} (${point.row.time}) queda antes de su ${of(before.type)} (${before.row.time}).${evening(point, points)} Si ${happened} después de medianoche, márquelo en esa hora como «al día siguiente».`;
}

/** Why the day as it is asked would not be in order; null when it would, or when nothing is asked yet. */
export function judgeDay(rows: readonly SheetRow[]): string | null {
    const points = pointsOf(rows);
    const place = misfitIndex(points);
    const point = place === null ? undefined : points[place];

    if (point === undefined || dayChanges(rows).length === 0) {
        return null;
    }

    const inverted = backwards(points, rows);

    if (inverted !== null) {
        return inverted;
    }

    const before = points[points.indexOf(point) - 1];

    return contracted(
        before === undefined
            ? `Su día quedaría sin una entrada antes de ${named(point)}.`
            : `Con esas horas, ${named(point)} no puede ir después de ${named(before)}.`,
    );
}

function span(points: readonly Point[]): string {
    const whole = daySpan(points);

    if (whole === null) {
        return 'Su día queda sin salida.';
    }

    const breaks = points.filter((point) => point.type === 'break_start');
    const [from] = breaks;
    const until = points.find((point) => point.type === 'break_end');
    const lunch =
        breaks.length === 1 && from !== undefined && until !== undefined
            ? ` con comida de ${from.row.time} a ${until.row.time}`
            : breaks.length > 1
              ? ` con ${breaks.length} comidas`
              : '';

    return `${points[0]?.row.time} a ${points.at(-1)?.row.time}${lunch}: ${duration(workedMinutes(points))}.`;
}

/** What happens with the rest: only a mark added is asked, or the week is read again. */
function consequence(rows: readonly SheetRow[]): string {
    const asked = dayChanges(rows);
    const [only] = asked;
    const kept = rows.filter((row) => row.markId !== null);

    if (asked.length !== 1 || only?.markId !== null || kept.length === 0) {
        return 'Si Recursos Humanos la aprueba, vuelve a revisar su semana.';
    }

    const rest =
        kept.length === 1
            ? `${article(kept[0]?.type ?? '')} ${of(kept[0]?.type ?? '')} no cambia`
            : 'las demás marcas no cambian';

    return `Solo se pide ${article(only.type)} ${of(only.type)}; ${rest}.`;
}

/** «Así quedaría su día»; null with nothing asked or with hours that do not fit. */
export function previewText(rows: readonly SheetRow[]): string | null {
    return dayChanges(rows).length === 0 || judgeDay(rows) !== null
        ? null
        : `${span(pointsOf(rows))} ${consequence(rows)}`;
}

/** «Al día siguiente» is offered to an hour earlier than the one of the row before, and stays once it is said. */
export function showsNextDay(
    rows: readonly SheetRow[],
    place: number,
): boolean {
    const row = rows[place];
    const before = rows[place - 1];

    return (
        row !== undefined &&
        (row.nextDay ||
            // Past midnight once, every mark after it may be too: a forgotten night shift.
            before?.nextDay === true ||
            (before !== undefined && row.time !== '' && row.time < before.time))
    );
}

/**
 * Nothing is sent with nothing asked, with a mark added and no hour, or (when the day was read) with hours that do not
 * fit.
 */
export function sendBlocked(rows: readonly SheetRow[], read: boolean): boolean {
    return (
        dayChanges(rows).length === 0 ||
        rows.some((row) => row.asked === null && !HOUR.test(row.time)) ||
        (read && judgeDay(rows) !== null)
    );
}
