import { weekRequests } from '@/lib/attendance/correction';
import { approvalOf } from '@/lib/attendance/overtime-approval';
import type { WeekRequest } from '@/lib/attendance/correction';
import { sendSigned } from '@/lib/attendance/signed-request';
import type { SignDeps, SignedRequest } from '@/lib/attendance/signed-request';

/**
 * A mark as «Mi semana» shows it: its type, its local time, whether it fell on the next day, whether RH corrected it and
 * why (criterio 8.1).
 */
export type WeekMark = {
    id: string;
    type: string;
    time: string;
    nextDay: boolean;
    corrected: boolean;
    reason: string | null;
    /** How much the mark proves (`strong`, `medium`, `basic` or `corrected`); null when the server named none. */
    evidence: string | null;
    /** The zone of a mark taken away from the person's center: «07:00 · hora de Tijuana». */
    clock?: string;
    /** Made without a connection and delivered later. */
    offline: boolean;
    /** Where RH's review of a mark made without a connection stands; null for any other mark. */
    review: MarkReview | null;
    /** Why RH said it was incorrect; only with that review. */
    reviewNote?: string;
};

/** Every mark made without a connection waits for RH (`pending`), which verifies it or says it is incorrect. */
export type MarkReview = 'pending' | 'verified' | 'incorrect';

/** Also where the authorization of its overtime stands, when the person's center asks it (criterio 2.10). */
export type WeekDay = ReturnType<typeof approvalOf> & {
    date: string;
    marks: WeekMark[];
    workedMinutes: number;
    scheduledMinutes: number;
    /** Of the minutes worked, those that were overtime: what the bar of the week draws apart. */
    overtimeMinutes: number;
    restDay: boolean;
    missingEnd: boolean;
    /** A working day, already over, with no marks and nothing that covers it: the week cannot be confirmed with it. */
    uncovered: boolean;
    /** Minutes late against the schedule's start time and the tolerance: shown, never sanctioned; null with nothing to compare. */
    lateMinutes?: number | null;
    /** Away that day with approved vacations or a leave (never its type): not a day they missed. Its marks still count. */
    absence?: 'vacation' | 'leave' | null;
};

export type WeekSummary = {
    ordinaryMinutes: number;
    overtimeMinutes: number;
    doubleMinutes: number;
    tripleMinutes: number;
    restDayMinutes: number;
    flags: string[];
};

/** One week of the person as the server tells it after their device signed. Never a position. */
export type WeekView = {
    name: string;
    week: { start: string; end: string };
    status: string;
    answeredAt: string | null;
    disputeReason: string | null;
    /** RH's answer to their dispute, with the week back to them to answer again; null when there is none. */
    resolution: string | null;
    /** The version of the week read; sent back with the answer, so it is about this week and not a changed one. */
    digest: string;
    /** Why it cannot be confirmed yet (`day_open`, `no_marks`, `uncovered_days`); null when it can. */
    blocked: string | null;
    /** The days (Y-m-d) of the week left without cover, also when the block is off and the person can confirm. */
    uncoveredDays: string[];
    days: WeekDay[];
    requests: WeekRequest[];
    summary: WeekSummary;
    confirmUrl: string | null;
    disputeUrl: string | null;
    previousUrl: string;
    nextUrl: string | null;
};

export type WeekOutcome =
    | { kind: 'done'; week: WeekView }
    | { kind: 'failed'; reason: string; week?: WeekView };

type Json = Record<string, unknown>;

function isJson(value: unknown): value is Json {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function text(value: unknown): string | null {
    return typeof value === 'string' ? value : null;
}

function mark(json: unknown): WeekMark[] {
    return isJson(json) &&
        typeof json['id'] === 'string' &&
        typeof json['type'] === 'string' &&
        typeof json['time'] === 'string'
        ? [
              {
                  id: json['id'],
                  type: json['type'],
                  time: json['time'],
                  nextDay: json['nextDay'] === true,
                  corrected: json['corrected'] === true,
                  reason: text(json['reason']),
                  evidence: text(json['evidence']),
                  offline: json['offline'] === true,
                  review: review(json['review']),
                  ...(typeof json['reviewNote'] === 'string' &&
                  review(json['review']) === 'incorrect'
                      ? { reviewNote: json['reviewNote'] }
                      : {}),
                  ...(typeof json['clock'] === 'string'
                      ? { clock: json['clock'] }
                      : {}),
              },
          ]
        : [];
}

/** RH's review of a mark as the server tells it; anything else is none. */
function review(value: unknown): MarkReview | null {
    return value === 'pending' || value === 'verified' || value === 'incorrect'
        ? value
        : null;
}

/** Only vacations or leave: anything else is not an absence. */
function away(absence: unknown): Pick<WeekDay, 'absence'> {
    return absence === 'vacation' || absence === 'leave' ? { absence } : {};
}

/** Only a number of minutes is a lateness; anything else is none. */
function late(minutes: unknown): Pick<WeekDay, 'lateMinutes'> {
    return typeof minutes === 'number' ? { lateMinutes: minutes } : {};
}

function day(json: unknown): WeekDay[] {
    return isJson(json) &&
        typeof json['date'] === 'string' &&
        Array.isArray(json['marks']) &&
        typeof json['workedMinutes'] === 'number' &&
        typeof json['scheduledMinutes'] === 'number' &&
        typeof json['overtimeMinutes'] === 'number'
        ? [
              {
                  date: json['date'],
                  marks: json['marks'].flatMap(mark),
                  workedMinutes: json['workedMinutes'],
                  scheduledMinutes: json['scheduledMinutes'],
                  overtimeMinutes: json['overtimeMinutes'],
                  restDay: json['restDay'] === true,
                  missingEnd: json['missingEnd'] === true,
                  uncovered: json['uncovered'] === true,
                  ...away(json['absence']),
                  ...late(json['lateMinutes']),
                  ...approvalOf(json['overtimeApproval']),
              },
          ]
        : [];
}

function summary(json: unknown): WeekSummary | null {
    if (!isJson(json) || !Array.isArray(json['flags'])) {
        return null;
    }

    const ordinary = json['ordinaryMinutes'];
    const overtime = json['overtimeMinutes'];
    const double = json['doubleMinutes'];
    const triple = json['tripleMinutes'];
    const restDay = json['restDayMinutes'];

    return typeof ordinary === 'number' &&
        typeof overtime === 'number' &&
        typeof double === 'number' &&
        typeof triple === 'number' &&
        typeof restDay === 'number'
        ? {
              ordinaryMinutes: ordinary,
              overtimeMinutes: overtime,
              doubleMinutes: double,
              tripleMinutes: triple,
              restDayMinutes: restDay,
              flags: json['flags'].filter(
                  (flag: unknown) => typeof flag === 'string',
              ),
          }
        : null;
}

/** The dates of the days without cover; anything that is not a date text is left out. */
function dates(json: unknown): string[] {
    return Array.isArray(json)
        ? json.filter((date: unknown) => typeof date === 'string')
        : [];
}

function period(json: unknown): WeekView['week'] | null {
    return isJson(json) &&
        typeof json['start'] === 'string' &&
        typeof json['end'] === 'string'
        ? { start: json['start'], end: json['end'] }
        : null;
}

/** The week in a server's answer; days or marks it cannot read are left out. Null when it is not a week. */
export function weekView(json: unknown): WeekView | null {
    if (!isJson(json) || !Array.isArray(json['days'])) {
        return null;
    }

    const name = text(json['name']);
    const status = text(json['status']);
    const previousUrl = text(json['previousUrl']);
    const digest = text(json['digest']);
    const range = period(json['week']);
    const hours = summary(json['summary']);

    return name === null ||
        status === null ||
        previousUrl === null ||
        digest === null ||
        range === null ||
        hours === null
        ? null
        : {
              name,
              week: range,
              status,
              answeredAt: text(json['answeredAt']),
              disputeReason: text(json['disputeReason']),
              resolution: text(json['resolution']),
              digest,
              blocked: text(json['blocked']),
              uncoveredDays: dates(json['uncoveredDays']),
              days: json['days'].flatMap(day),
              requests: weekRequests(json['requests']),
              summary: hours,
              confirmUrl: text(json['confirmUrl']),
              disputeUrl: text(json['disputeUrl']),
              previousUrl,
              nextUrl: text(json['nextUrl']),
          };
}

const BY_STATUS: Partial<Record<number, string>> = {
    404: 'not_verified',
    429: 'throttled',
};

export async function failure(response: Response): Promise<WeekOutcome> {
    const body: unknown =
        response.status === 422 ? await response.json() : null;
    const reason = isJson(body)
        ? (text(body['reason']) ?? 'invalid')
        : BY_STATUS[response.status];
    const now = isJson(body) ? weekView(body['week']) : null;

    return {
        kind: 'failed',
        reason: reason ?? 'failed',
        ...(now === null ? {} : { week: now }),
    };
}

/**
 * Reads or answers a week: a challenge of the week's options, signed by the device (the person verifies with their
 * fingerprint, face or PIN), sent with `body` to `url`. Never throws.
 */
export async function sendWeek(
    request: SignedRequest,
    deps: SignDeps,
): Promise<WeekOutcome> {
    try {
        const response = await sendSigned(request, deps);

        if (typeof response === 'string') {
            return { kind: 'failed', reason: response };
        }

        if (!response.ok) {
            return failure(response);
        }

        const week = weekView(await response.json());

        return week === null
            ? { kind: 'failed', reason: 'failed' }
            : { kind: 'done', week };
    } catch {
        return { kind: 'failed', reason: 'failed' };
    }
}
