/** Which day «Corregir este día» opens, and on what rows. */
import type { WeekRequest } from '@/lib/attendance/correction';
import { addedRow, sheetRows } from '@/lib/attendance/day-correction';
import type { SheetDay, SheetRow } from '@/lib/attendance/day-correction';
import { markName } from '@/lib/attendance/next-step';
import type { MarkType } from '@/lib/attendance/next-step';

export type DayAsk = {
    day: SheetDay;
    requests: readonly WeekRequest[];
    /** The hour of a mark just refused: the sheet opens on it. */
    time?: string;
    /** The marks of the day were read: without them only the server can say whether the hours fit. */
    read: boolean;
};

/** A day of «Mi semana». */
export function weekAsk(
    week: { days: readonly SheetDay[]; requests: readonly WeekRequest[] },
    date: string,
): DayAsk {
    return {
        day: week.days.find((day) => day.date === date) ?? { date, marks: [] },
        requests: week.requests,
        read: true,
    };
}

/** From Marcar, with nothing of the week read. */
export function refusedAsk({
    date,
    time,
}: {
    date: string;
    time: string;
}): DayAsk {
    return { day: { date, marks: [] }, requests: [], time, read: false };
}

/** The rows of the day; with none, or with a mark refused, one to add. */
export function openingRows({ day, requests, time }: DayAsk): SheetRow[] {
    const rows = sheetRows(day, requests);

    return rows.length === 0 || time !== undefined
        ? [...rows, addedRow(rows, 'new-0', time)]
        : rows;
}

/** «La salida fue después de medianoche, al día siguiente». */
export function nextDayLabel(type: MarkType): string {
    const article = type === 'break_end' ? 'El' : 'La';

    return `${article} ${markName(type).toLowerCase()} fue después de medianoche, al día siguiente`;
}
