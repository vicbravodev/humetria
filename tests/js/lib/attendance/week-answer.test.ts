import { describe, expect, it, vi } from 'vitest';
import { answerWeek } from '@/lib/attendance/week-answer';
import type { WeekView } from '@/lib/attendance/week';
import type { SignedKey } from '@/lib/webauthn';

const key: SignedKey = {
    rawId: new Uint8Array([9]).buffer,
    type: 'public-key',
    response: {
        clientDataJSON: new Uint8Array([1]).buffer,
        authenticatorData: new Uint8Array([2]).buffer,
        signature: new Uint8Array([3]).buffer,
        userHandle: null,
    },
};

const week: WeekView = {
    name: 'Ana López',
    week: { start: '2026-11-02', end: '2026-11-08' },
    status: 'pending',
    answeredAt: null,
    disputeReason: null,
    resolution: null,
    digest: 'a'.repeat(64),
    blocked: null,
    uncoveredDays: [],
    days: [
        {
            date: '2026-11-02',
            marks: [
                {
                    id: 'm1',
                    type: 'start',
                    time: '09:00',
                    nextDay: false,
                    corrected: true,
                    reason: 'El QR no cargaba.',
                    evidence: 'corrected',
                    offline: false,
                    review: null,
                },
            ],
            workedMinutes: 540,
            scheduledMinutes: 480,
            overtimeMinutes: 60,
            restDay: false,
            missingEnd: false,
            uncovered: false,
        },
    ],
    requests: [
        {
            id: 'r1',
            markId: 'm1',
            type: 'start',
            day: '2026-11-02',
            date: '2026-11-02',
            time: '08:55',
            previous: '09:00',
            status: 'rejected',
            superseded: false,
            note: 'Llegaste a las 9:00.',
        },
    ],
    summary: {
        ordinaryMinutes: 480,
        overtimeMinutes: 60,
        doubleMinutes: 60,
        tripleMinutes: 0,
        restDayMinutes: 0,
        flags: ['day_over_12_hours'],
    },
    confirmUrl: '/me/acme/week/2026-11-02/confirm',
    disputeUrl: '/me/acme/week/2026-11-02/dispute',
    previousUrl: '/me/acme/week/2026-10-26',
    nextUrl: null,
};

const begun = {
    pending: 'p-1',
    options: { challenge: 'AQID', rpId: 'localhost' },
};

function server(...answers: [number, unknown][]) {
    const fetcher = vi.fn<typeof fetch>();
    answers.forEach(([status, body]) =>
        fetcher.mockResolvedValueOnce(
            new Response(JSON.stringify(body), { status }),
        ),
    );

    return fetcher;
}

function bodyOf(call: Parameters<typeof fetch> | undefined): unknown {
    const body = call?.[1]?.body;

    return typeof body === 'string' ? JSON.parse(body) : null;
}

const url = '/me/acme/week/2026-11-02/confirm';

describe('answerWeek', () => {
    it('begins the acta with the digest, signs its challenge and completes it, keeping the tickets of the answer', async () => {
        const fetcher = server([200, begun], [200, { ...week, tickets: [] }]);
        const onAnswer = vi.fn();
        const getKey = vi.fn(() => Promise.resolve(key));

        expect(
            await answerWeek(
                url,
                { digest: week.digest },
                { fetcher, getKey, xsrf: 't', onAnswer },
            ),
        ).toEqual({ kind: 'done', week });
        expect(bodyOf(fetcher.mock.calls[0])).toEqual({ digest: week.digest });
        expect(bodyOf(fetcher.mock.calls[1])).toMatchObject({
            pending: 'p-1',
        });
        expect(fetcher.mock.calls[1]?.[0]).toBe(url);
        await vi.waitFor(() =>
            expect(onAnswer).toHaveBeenCalledWith({ ...week, tickets: [] }),
        );
    });

    it('ends at the start with the refusal and the week as it is now, or with the week given back as it was', async () => {
        const getKey = vi.fn(() => Promise.resolve(key));

        expect(
            await answerWeek(
                url,
                {},
                {
                    fetcher: server([422, { reason: 'uncovered_days', week }]),
                    getKey,
                    xsrf: null,
                },
            ),
        ).toEqual({ kind: 'failed', reason: 'uncovered_days', week });
        expect(
            await answerWeek(
                url,
                {},
                { fetcher: server([200, week]), getKey, xsrf: null },
            ),
        ).toEqual({ kind: 'done', week });
        expect(
            await answerWeek(
                url,
                {},
                { fetcher: server([404, {}]), getKey, xsrf: null },
            ),
        ).toEqual({ kind: 'failed', reason: 'not_verified' });
        expect(getKey).not.toHaveBeenCalled();
    });

    it('says why it did not end in an answer: the prompt closed, a refusal after signing, an answer it cannot read, no network', async () => {
        const closed = () =>
            Promise.reject(new DOMException('closed', 'NotAllowedError'));

        expect(
            await answerWeek(
                url,
                {},
                { fetcher: server([200, begun]), getKey: closed, xsrf: null },
            ),
        ).toEqual({ kind: 'failed', reason: 'cancelled' });
        expect(
            await answerWeek(
                url,
                {},
                {
                    fetcher: server(
                        [200, begun],
                        [422, { reason: 'week_changed', week }],
                    ),
                    getKey: () => Promise.resolve(key),
                    xsrf: null,
                },
            ),
        ).toEqual({ kind: 'failed', reason: 'week_changed', week });
        expect(
            await answerWeek(
                url,
                {},
                {
                    fetcher: server([200, begun], [200, { nothing: true }]),
                    getKey: () => Promise.resolve(key),
                    xsrf: null,
                },
            ),
        ).toEqual({ kind: 'failed', reason: 'failed' });
        expect(
            await answerWeek(
                url,
                {},
                {
                    fetcher: vi
                        .fn<typeof fetch>()
                        .mockRejectedValue(new TypeError()),
                    getKey: () => Promise.resolve(key),
                    xsrf: null,
                },
            ),
        ).toEqual({ kind: 'failed', reason: 'failed' });
    });
});
