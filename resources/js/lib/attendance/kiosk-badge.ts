import { xsrfToken } from '@/lib/assistant/xsrf';
import type { Agreement } from '@/lib/attendance/punch-agreement';
import { weekView } from '@/lib/attendance/week';
import type { WeekView } from '@/lib/attendance/week';

/**
 * The center's tablet with a badge and a PIN (criterio 5.5): what it sends and what it reads. The screen's credential is its
 * httpOnly cookie; nothing of the person is kept anywhere but in the page's memory, and only until the screen rests.
 */

type Json = Record<string, unknown>;

function isJson(value: unknown): value is Json {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/** The alphabet of a badge's code (Crockford's: no I, L, O nor U) and its length. */
const BADGE = /^[0-9A-HJKMNP-TV-Z]{12}$/;

/**
 * The code of a badge as its QR or its print writes it: in any case, with spaces or dashes, O, I or L for the digits they look
 * like (as the server reads it). Null for any other text, such as an address or the QR of a screen.
 */
export function badgeCode(text: string): string | null {
    const code = text
        .replace(/[^0-9A-Za-z]/g, '')
        .toUpperCase()
        .replace(/O/g, '0')
        .replace(/[IL]/g, '1');

    return BADGE.test(code) ? code : null;
}

/**
 * What the server answered a step: its body, a refusal with its reason (`invalid` for a validation error), the screen gone
 * (404: revoked, or its center archived), the page expired (419), too many tries (429), no connection, or anything else.
 */
export type KioskAnswer =
    | { kind: 'ok'; body: Json }
    | { kind: 'refused'; reason: string; body: Json }
    | { kind: 'gone' | 'expired' | 'throttled' | 'offline' | 'failed' };

const BY_STATUS: Partial<Record<number, 'gone' | 'expired' | 'throttled'>> = {
    404: 'gone',
    419: 'expired',
    429: 'throttled',
};

export type KioskDeps = { fetcher: typeof fetch; cookies: () => string };

const WAIT_MS = 15_000;

async function read(response: Response): Promise<KioskAnswer> {
    const known = BY_STATUS[response.status];

    if (known !== undefined) {
        return { kind: known };
    }

    if (response.status !== 200 && response.status !== 422) {
        return { kind: 'failed' };
    }

    const body: unknown = await response.json();

    if (!isJson(body)) {
        return { kind: 'failed' };
    }

    if (response.status === 200) {
        return { kind: 'ok', body };
    }

    const reason = body['reason'];

    return {
        kind: 'refused',
        reason: typeof reason === 'string' ? reason : 'invalid',
        body,
    };
}

/**
 * A step of the tablet, posted as JSON with the CSRF token of the moment (read from its cookie at each request). Never
 * throws: a request that does not reach the server is `offline`, an answer it cannot read is `failed`.
 */
export async function kioskPost(
    url: string,
    body: Json,
    deps: KioskDeps = {
        fetcher: (...args) => fetch(...args),
        cookies: () => document.cookie,
    },
): Promise<KioskAnswer> {
    const xsrf = xsrfToken(deps.cookies());
    let response: Response;

    try {
        response = await deps.fetcher(url, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            signal: AbortSignal.timeout(WAIT_MS),
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                ...(xsrf === null ? {} : { 'X-XSRF-TOKEN': xsrf }),
            },
            body: JSON.stringify(body),
        });
    } catch {
        return { kind: 'offline' };
    }

    try {
        return await read(response);
    } catch {
        return { kind: 'failed' };
    }
}

/** A mark of the person's day as the tablet shows it: its type and its time. */
export type KioskMark = { type: string; time: string };

/** Who the badge and the PIN named, their day, what may come next and the agreement while it waits for them. */
export type KioskPerson = {
    name: string;
    marks: KioskMark[];
    next: string[];
    agreement: Agreement | null;
};

function marks(json: unknown): KioskMark[] {
    return Array.isArray(json)
        ? json.flatMap((mark: unknown) =>
              isJson(mark) &&
              typeof mark['type'] === 'string' &&
              typeof mark['time'] === 'string' &&
              typeof mark['date'] === 'string'
                  ? [{ type: mark['type'], time: mark['time'] }]
                  : [],
          )
        : [];
}

export function agreementOf(json: unknown): Agreement | null {
    return isJson(json) &&
        typeof json['version'] === 'number' &&
        typeof json['body'] === 'string'
        ? { version: json['version'], body: json['body'] }
        : null;
}

/** The person in an answer of `identify`, `first`, `accept` or `mark`; null when it names nobody. */
export function kioskPerson(json: Json): KioskPerson | null {
    const { name, next } = json;

    if (
        typeof name !== 'string' ||
        !Array.isArray(next) ||
        !Array.isArray(json['marks'])
    ) {
        return null;
    }

    return {
        name,
        marks: marks(json['marks']),
        next: next.filter((type: unknown) => typeof type === 'string'),
        agreement: agreementOf(json['agreement']),
    };
}

/** The week under way or the last one over: the only two the tablet shows (criterio 8.1). */
export type Which = 'current' | 'previous';

/** A week at the tablet: as «Mi semana» reads it, which one it is and what the person may answer. */
export type KioskWeek = WeekView & {
    which: Which;
    canConfirm: boolean;
    canDispute: boolean;
};

/** The week in an answer of the tablet; null when it is not one. It has no addresses: every step goes by its ticket. */
export function kioskWeek(json: unknown): KioskWeek | null {
    if (!isJson(json)) {
        return null;
    }

    const which = json['which'];
    const view = weekView({ previousUrl: '', ...json });

    return view === null || (which !== 'current' && which !== 'previous')
        ? null
        : {
              ...view,
              which,
              canConfirm: json['canConfirm'] === true,
              canDispute: json['canDispute'] === true,
          };
}
