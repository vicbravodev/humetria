/**
 * Whether the day as the person asks it would stay in order: which hour does not fit and why, how it would read, and
 * whether it can be sent. Said before signing; the server decides.
 */
import { contracted, minutesOf } from '@/lib/attendance/correction-day';
import { dayChanges } from '@/lib/attendance/day-correction';
import type { SheetRow } from '@/lib/attendance/day-correction';
import {
    daySpan,
    misfitIndex,
    workedMinutes,
} from '@/lib/attendance/day-sequence';
import type { DayPoint } from '@/lib/attendance/day-sequence';
import { markName } from '@/lib/attendance/next-step';
import { duration } from '@/lib/attendance/week-text';

type Point = DayPoint & { row: SheetRow };

const DAY = 24 * 60;
const HOUR = /^([01]\d|2[0-3]):[0-5]\d$/u;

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
): { pair: [Point, Point]; why: string } | null {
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

    return {
        pair: [point, before],
        why: `Su ${of(point.type)} (${point.row.time}) queda antes de su ${of(before.type)} (${before.row.time}).${evening(point, points)} Si ${happened} después de medianoche, márquelo en esa hora como «al día siguiente».`,
    };
}

export type Misfit = {
    /** The row whose hour field is marked. */
    key: string;
    why: string;
};

/** The hour that keeps the day as asked out of order, and why; null when it would be, or nothing is asked yet. */
export function dayMisfit(rows: readonly SheetRow[]): Misfit | null {
    const points = pointsOf(rows);
    const place = misfitIndex(points);
    const point = place === null ? undefined : points[place];

    if (point === undefined || dayChanges(rows).length === 0) {
        return null;
    }

    const inverted = backwards(points, rows);

    if (inverted !== null) {
        return { key: changedOf(inverted.pair).key, why: inverted.why };
    }

    const before = points[points.indexOf(point) - 1];

    return {
        key: changedOf(before === undefined ? [point] : [point, before]).key,
        why: contracted(
            before === undefined
                ? `Su día quedaría sin una entrada antes de ${named(point)}.`
                : `Con esas horas, ${named(point)} no puede ir después de ${named(before)}.`,
        ),
    };
}

/** Of the marks that clash, the one the person changed; else the one that does not follow. */
function changedOf(pair: readonly [Point, ...Point[]]): SheetRow {
    const touched = pair.find((point) => dayChanges([point.row]).length > 0);

    return (touched ?? pair[0]).row;
}

/** The way to be able to send: a locked hour is not theirs to change; only RH can take it back (criterio 5.4). */
export function misfitHelp(rows: readonly SheetRow[]): string | null {
    const misfit = dayMisfit(rows);

    if (misfit === null) {
        return null;
    }

    return rows.some((row) => row.key === misfit.key && row.asked !== null)
        ? 'Esa hora ya está pedida: para poder enviar, pida a Recursos Humanos que la rechace.'
        : 'Corrija la hora marcada o agregue la marca que falta para poder enviar.';
}

export const judgeDay = (rows: readonly SheetRow[]): string | null =>
    dayMisfit(rows)?.why ?? null;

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
