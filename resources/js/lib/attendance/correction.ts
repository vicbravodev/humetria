import type { MarkType } from '@/lib/attendance/next-step';

/** One change a person asks of a day: a mark of theirs (`markId`) or one they forgot, and the time on their clock. */
export type DayChange = {
    markId: string | null;
    type: MarkType;
    /** HH:MM, as the person's clock reads it. */
    time: string;
    /** The time fell after midnight, on the day after the one corrected. */
    nextDay: boolean;
};

/** What a person asks RH to correct of one day: every change of it and why, signed once. */
export type DayDraft = {
    /** The local day (Y-m-d). */
    date: string;
    changes: DayChange[];
    reason: string;
};

/** The calendar day after a date (Y-m-d), whatever the browser's time zone. */
export function dayAfter(date: string): string {
    const [year = 0, month = 1, day = 1] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day + 1))
        .toISOString()
        .slice(0, 10);
}

/** The body the server takes: each local time as «Y-m-d H:i», and the week to give back when there is one. */
export function correctionBody(
    draft: DayDraft,
    start: string | null,
): Record<string, unknown> {
    return {
        changes: draft.changes.map((change) => ({
            mark_id: change.markId,
            mark_type: change.type,
            proposed_at: `${change.nextDay ? dayAfter(draft.date) : draft.date} ${change.time}`,
        })),
        reason: draft.reason.trim(),
        ...(start === null ? {} : { start }),
    };
}

/** A validation error has no reason of its own: tell the person what the form needs. */
export function correctionReason(reason: string): string {
    return reason === 'invalid' ? 'invalid_request' : reason;
}

/**
 * The day (Y-m-d) and the time (HH:MM) of an instant in the company's time zone, whatever the phone's: what a mark refused
 * just now would have been.
 */
export function clockNow(
    now: Date,
    timeZone: string,
): { date: string; time: string } {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(now);
    const part = (type: Intl.DateTimeFormatPartTypes) =>
        parts.find((item) => item.type === type)?.value ?? '';

    return {
        date: `${part('year')}-${part('month')}-${part('day')}`,
        time: `${part('hour')}:${part('minute')}`,
    };
}

/** A request of the person to correct their week: what they asked, where it stands and RH's note. */
export type WeekRequest = {
    id: string;
    markId: string | null;
    type: string;
    /** The day of the shift it was asked for (Y-m-d). */
    day: string;
    date: string;
    time: string;
    /** The hour of the mark it corrects; null for one that is added. */
    previous: string | null;
    status: string;
    /** Rejected, then asked again and approved: it says nothing of its day any more. */
    superseded: boolean;
    note: string | null;
};

function text(value: unknown): string | null {
    return typeof value === 'string' ? value : null;
}

function request(json: unknown): WeekRequest[] {
    if (typeof json !== 'object' || json === null || Array.isArray(json)) {
        return [];
    }

    const read = (key: string): string | null =>
        key in json ? text(Reflect.get(json, key)) : null;
    const id = read('id');
    const type = read('type');
    const date = read('date');
    const time = read('time');
    const status = read('status');

    return id === null ||
        type === null ||
        date === null ||
        time === null ||
        status === null
        ? []
        : [
              {
                  id,
                  markId: read('markId'),
                  type,
                  day: read('day') ?? date,
                  date,
                  time,
                  previous: read('previous'),
                  status,
                  superseded: Reflect.get(json, 'superseded') === true,
                  note: read('note'),
              },
          ];
}

/** The person's requests in a server's answer; those it cannot read are left out, and none is no list. */
export function weekRequests(json: unknown): WeekRequest[] {
    return Array.isArray(json) ? json.flatMap(request) : [];
}
