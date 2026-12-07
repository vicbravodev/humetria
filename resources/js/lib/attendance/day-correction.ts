/**
 * «Corregir este día» on the portal: the person's day as rows of marks, what of it they change, how it would read and why
 * it cannot be sent. Said before signing; the server decides.
 */
import type { DayChange, WeekRequest } from '@/lib/attendance/correction';
import { isMarkType } from '@/lib/attendance/next-step';
import type { MarkType } from '@/lib/attendance/next-step';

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
