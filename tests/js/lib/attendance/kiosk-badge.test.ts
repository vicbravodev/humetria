import { describe, expect, it, vi } from 'vitest';
import {
    badgeCode,
    kioskPerson,
    kioskPost,
    kioskWeek,
} from '@/lib/attendance/kiosk-badge';

function answer(status: number, body: unknown): typeof fetch {
    return vi.fn(async () =>
        Promise.resolve(
            new Response(JSON.stringify(body), {
                status,
                headers: { 'Content-Type': 'application/json' },
            }),
        ),
    );
}

describe('badgeCode', () => {
    it('reads the code of a badge however its QR or its print writes it', () => {
        expect(badgeCode('K7M2Q9XR4T8P')).toBe('K7M2Q9XR4T8P');
        expect(badgeCode(' k7m2-q9xr-4t8p ')).toBe('K7M2Q9XR4T8P');
        expect(badgeCode('K7M2 Q9XR 4T8P')).toBe('K7M2Q9XR4T8P');
    });

    it('takes O, I and L for the digits they look like, as the server does', () => {
        expect(badgeCode('KOM2Q9XRIT8L')).toBe('K0M2Q9XR1T81');
    });

    it('is nothing for text that cannot be a badge: an address, the QR of a screen, a code too short or too long', () => {
        expect(badgeCode('https://humetria.test/me/acme/punch?q=1.abc')).toBe(
            null,
        );
        expect(badgeCode('K7M2Q9XR4T8')).toBe(null);
        expect(badgeCode('K7M2Q9XR4T8PP')).toBe(null);
        expect(badgeCode('K7M2Q9XR4T8U')).toBe(null);
        expect(badgeCode('')).toBe(null);
    });
});

describe('kioskPost', () => {
    it('posts JSON with the screen cookie and the CSRF token of the moment, and gives the answer', async () => {
        const fetcher = answer(200, { name: 'Ana López', ticket: 't' });

        expect(
            await kioskPost(
                '/a/acme/kiosk/identify',
                { badge: 'K7M2', pin: '482913' },
                { fetcher, cookies: () => 'a=1; XSRF-TOKEN=abc%3D' },
            ),
        ).toEqual({
            kind: 'ok',
            body: { name: 'Ana López', ticket: 't' },
        });
        expect(fetcher).toHaveBeenCalledWith(
            '/a/acme/kiosk/identify',
            expect.objectContaining({
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                body: JSON.stringify({ badge: 'K7M2', pin: '482913' }),
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': 'abc=',
                },
            }),
        );
    });

    it('sends no CSRF header when there is no cookie', async () => {
        const fetcher = answer(200, {});

        await kioskPost('/x', {}, { fetcher, cookies: () => '' });

        expect(fetcher).toHaveBeenCalledWith(
            '/x',
            expect.objectContaining({
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
            }),
        );
    });
});

describe('kioskPost by default', () => {
    it('uses the page\'s fetch and its cookies', async () => {
        const fetcher = answer(200, { ok: true });
        vi.stubGlobal('fetch', fetcher);
        vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=tok' });

        expect(await kioskPost('/x', {})).toEqual({
            kind: 'ok',
            body: { ok: true },
        });
        expect(fetcher).toHaveBeenCalledWith(
            '/x',
            expect.objectContaining({
                headers: expect.objectContaining({ 'X-XSRF-TOKEN': 'tok' }),
            }),
        );
        vi.unstubAllGlobals();
    });
});

describe('kioskPost refused', () => {
    it('gives the reason of a refusal, with what came with it', async () => {
        expect(
            await kioskPost(
                '/x',
                {},
                {
                    fetcher: answer(422, {
                        reason: 'day_already_open',
                        ticket: 'n',
                    }),
                    cookies: () => '',
                },
            ),
        ).toEqual({
            kind: 'refused',
            reason: 'day_already_open',
            body: { reason: 'day_already_open', ticket: 'n' },
        });
    });

    it('calls a validation error without a reason `invalid`', async () => {
        expect(
            await kioskPost(
                '/x',
                {},
                {
                    fetcher: answer(422, { errors: { pin: ['x'] } }),
                    cookies: () => '',
                },
            ),
        ).toEqual({
            kind: 'refused',
            reason: 'invalid',
            body: { errors: { pin: ['x'] } },
        });
    });

    it.each([
        [404, 'gone'],
        [419, 'expired'],
        [429, 'throttled'],
        [500, 'failed'],
        [503, 'failed'],
    ])('tells a %s as %s', async (status, kind) => {
        expect(
            await kioskPost(
                '/x',
                {},
                { fetcher: answer(status, {}), cookies: () => '' },
            ),
        ).toEqual({ kind });
    });

    it('is offline when the request never reaches the server, and never throws', async () => {
        const fetcher: typeof fetch = vi.fn(async () =>
            Promise.reject(new TypeError('offline')),
        );

        expect(
            await kioskPost('/x', {}, { fetcher, cookies: () => '' }),
        ).toEqual({ kind: 'offline' });
    });

    it('fails an answer that is not JSON, as from a captive portal', async () => {
        const fetcher: typeof fetch = vi.fn(async () =>
            Promise.resolve(new Response('<html>Wi-Fi</html>')),
        );

        expect(
            await kioskPost('/x', {}, { fetcher, cookies: () => '' }),
        ).toEqual({ kind: 'failed' });
    });

    it('fails a 200 whose body is not an object', async () => {
        expect(
            await kioskPost(
                '/x',
                {},
                { fetcher: answer(200, [1]), cookies: () => '' },
            ),
        ).toEqual({ kind: 'failed' });
    });
});

describe('kioskPerson', () => {
    const body = {
        name: 'Ana López',
        marks: [
            { type: 'start', time: '07:58', date: '2026-11-11', clock: null },
            { type: 'nope', time: '08:00' },
            'x',
        ],
        next: ['break_start', 'end', 3],
        agreement: null,
        ticket: 'abc',
    };

    it('reads who the badge named, their day, what comes next and the agreement while it waits', () => {
        expect(kioskPerson(body)).toEqual({
            name: 'Ana López',
            marks: [{ type: 'start', time: '07:58' }],
            next: ['break_start', 'end'],
            agreement: null,
        });
        expect(
            kioskPerson({
                ...body,
                agreement: { version: 4, body: 'Texto' },
            })?.agreement,
        ).toEqual({ version: 4, body: 'Texto' });
    });

    it('is nothing without a name or a day', () => {
        expect(kioskPerson({ ...body, name: 3 })).toBe(null);
        expect(kioskPerson({ ...body, next: 'end' })).toBe(null);
        expect(kioskPerson({ ...body, marks: null })).toBe(null);
    });

    it('takes no agreement it cannot read', () => {
        expect(
            kioskPerson({ ...body, agreement: { version: '4', body: 'x' } })
                ?.agreement,
        ).toBe(null);
    });
});

describe('kioskWeek', () => {
    const week = {
        name: 'Ana López',
        week: { start: '2026-11-02', end: '2026-11-08' },
        status: 'pending',
        answeredAt: null,
        answeredWithBadge: false,
        disputeReason: null,
        resolution: null,
        digest: 'a'.repeat(64),
        blocked: null,
        uncoveredDays: [],
        days: [],
        requests: [],
        summary: {
            ordinaryMinutes: 0,
            overtimeMinutes: 0,
            doubleMinutes: 0,
            tripleMinutes: 0,
            restDayMinutes: 0,
            flags: [],
        },
        which: 'previous',
        canConfirm: true,
        canDispute: true,
        ticket: 'abc',
    };

    it('reads the week the tablet shows, which one it is and what the person may answer', () => {
        expect(kioskWeek(week)).toMatchObject({
            name: 'Ana López',
            status: 'pending',
            digest: 'a'.repeat(64),
            which: 'previous',
            canConfirm: true,
            canDispute: true,
        });
        expect(kioskWeek({ ...week, which: 'current' })?.which).toBe('current');
    });

    it('lets the person answer only what the server says', () => {
        expect(
            kioskWeek({ ...week, canConfirm: 'yes', canDispute: 1 }),
        ).toMatchObject({ canConfirm: false, canDispute: false });
    });

    it('is nothing when it is not a week', () => {
        expect(kioskWeek({ ...week, days: null })).toBe(null);
        expect(kioskWeek({ ...week, which: 'next' })).toBe(null);
        expect(kioskWeek('x')).toBe(null);
    });
});
