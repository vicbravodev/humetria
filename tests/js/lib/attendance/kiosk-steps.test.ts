import { describe, expect, it } from 'vitest';
import type { KioskPerson, KioskWeek } from '@/lib/attendance/kiosk-badge';
import { opened, stepped } from '@/lib/attendance/kiosk-steps';

const agreement = { version: 4, body: 'Texto del acuerdo' };
const day = {
    name: 'Ana López',
    marks: [{ type: 'start', time: '07:58', date: '2026-11-11', clock: null }],
    next: ['break_start', 'end'],
    agreement: null,
    ticket: 't2',
};
const ana: KioskPerson = {
    name: 'Ana López',
    marks: [],
    next: ['start'],
    agreement: null,
};
const weekBody = {
    name: 'Ana López',
    week: { start: '2026-11-02', end: '2026-11-08' },
    status: 'pending',
    answeredAt: null,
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
};

describe('opened', () => {
    it('greets the person the badge and the PIN named, with the ticket of the next step', () => {
        expect(opened({ kind: 'ok', body: day })).toEqual({
            view: { step: 'greeting', refusal: null },
            person: {
                name: 'Ana López',
                marks: [{ type: 'start', time: '07:58' }],
                next: ['break_start', 'end'],
                agreement: null,
            },
            ticket: 't2',
            replay: false,
            reload: false,
        });
    });

    it('shows the agreement first while it waits for the person', () => {
        expect(
            opened({ kind: 'ok', body: { ...day, agreement } }).view,
        ).toEqual({ step: 'agreement', agreement });
    });

    it('says every badge and PIN that fails the same, whatever the reason', () => {
        for (const reason of ['not_recognized', 'invalid', 'anything']) {
            expect(
                opened({ kind: 'refused', reason, body: { reason } }).view,
            ).toEqual({ step: 'problem', reason: 'not_recognized' });
        }
    });

    it('loads the page again when the screen is gone or the page expired', () => {
        expect(opened({ kind: 'gone' })).toMatchObject({
            reload: true,
            person: null,
        });
        expect(opened({ kind: 'expired' }).reload).toBe(true);
    });

    it('says too many tries, no connection or a failure, with nobody named', () => {
        for (const kind of ['throttled', 'offline', 'failed'] as const) {
            expect(opened({ kind })).toEqual({
                view: { step: 'problem', reason: kind },
                person: null,
                ticket: null,
                replay: false,
                reload: false,
            });
        }
    });

    it('fails an answer that names nobody', () => {
        expect(opened({ kind: 'ok', body: { ticket: 'x' } }).view).toEqual({
            step: 'problem',
            reason: 'failed',
        });
    });
});

describe('stepped: the agreement and the mark', () => {
    const context = { person: ana, week: null, type: 'start' };

    it('greets the person once the agreement is accepted', () => {
        expect(stepped('accept', { kind: 'ok', body: day }, context)).toEqual(
            expect.objectContaining({
                view: { step: 'greeting', refusal: null },
                ticket: 't2',
            }),
        );
    });

    it('shows the mark taken, with its time and where it was taken', () => {
        expect(
            stepped(
                'mark',
                { kind: 'ok', body: { ...day, flag: 'visit' } },
                context,
            ).view,
        ).toEqual({
            step: 'marked',
            type: 'start',
            time: '07:58',
            flag: 'visit',
        });
        expect(
            stepped('mark', { kind: 'ok', body: { ticket: 'x' } }, context)
                .view,
        ).toEqual({ step: 'marked', type: 'start', time: '', flag: null });
    });

    it('says why a mark was refused, with the steps the server offers now and a new ticket', () => {
        const refusal = stepped(
            'mark',
            {
                kind: 'refused',
                reason: 'day_already_open',
                body: {
                    reason: 'day_already_open',
                    next: ['end'],
                    ticket: 'n',
                },
            },
            context,
        );

        expect(refusal.view).toEqual({
            step: 'greeting',
            refusal: 'Ya marcó su entrada.',
        });
        expect(refusal.person?.next).toEqual(['end']);
        expect(refusal.ticket).toBe('n');
    });

    it('shows the agreement again when the mark needs it or its version changed', () => {
        for (const reason of ['agreement_not_accepted', 'agreement_outdated']) {
            expect(
                stepped(
                    reason === 'agreement_outdated' ? 'accept' : 'mark',
                    {
                        kind: 'refused',
                        reason,
                        body: { agreement, ticket: 'n' },
                    },
                    context,
                ).view,
            ).toEqual({ step: 'agreement', agreement });
        }
    });

    it('fails a validation error of the mark', () => {
        expect(
            stepped(
                'mark',
                { kind: 'refused', reason: 'invalid', body: {} },
                context,
            ).view,
        ).toEqual({ step: 'problem', reason: 'failed' });
    });

    it('asks the badge and the PIN again for a dead ticket, and keeps the step to replay', () => {
        expect(
            stepped(
                'mark',
                { kind: 'refused', reason: 'start_over', body: {} },
                context,
            ),
        ).toEqual({
            view: { step: 'badge', again: true },
            person: null,
            ticket: null,
            replay: true,
            reload: false,
        });
    });
});

describe('stepped: the week', () => {
    const week: KioskWeek = {
        ...weekBody,
        uncoveredDays: [],
        days: [],
        requests: [],
        confirmUrl: null,
        disputeUrl: null,
        previousUrl: '',
        nextUrl: null,
        which: 'previous',
        canConfirm: true,
        canDispute: true,
    };
    const context = { person: ana, week, type: 'start' };

    it('shows the week read or answered, with the ticket of the next step', () => {
        const read = stepped(
            'week/confirm',
            {
                kind: 'ok',
                body: { ...weekBody, status: 'confirmed', ticket: 'w' },
            },
            context,
        );

        expect(read.view).toMatchObject({
            step: 'week',
            refusal: null,
            week: { status: 'confirmed' },
        });
        expect(read.ticket).toBe('w');
        expect(read.person).toBe(ana);
    });

    it('fails an answer that is not a week', () => {
        expect(
            stepped('week', { kind: 'ok', body: { ticket: 'w' } }, context)
                .view,
        ).toEqual({ step: 'problem', reason: 'failed' });
    });

    it('shows the week as it is now when it changed, with why the answer was refused', () => {
        const changed = stepped(
            'week/dispute',
            {
                kind: 'refused',
                reason: 'week_changed',
                body: {
                    reason: 'week_changed',
                    week: { ...weekBody, digest: 'b'.repeat(64) },
                    ticket: 'n',
                },
            },
            context,
        );

        expect(changed.view).toMatchObject({
            step: 'week',
            week: { digest: 'b'.repeat(64) },
            refusal: expect.stringContaining('Revísela de nuevo'),
        });
        expect(changed.ticket).toBe('n');
    });

    it('keeps the week it had when the refusal brings none', () => {
        expect(
            stepped(
                'week/confirm',
                {
                    kind: 'refused',
                    reason: 'week_not_over',
                    body: { ticket: 'n' },
                },
                context,
            ).view,
        ).toMatchObject({ step: 'week', week: { digest: 'a'.repeat(64) } });
    });

    it('fails a refusal with no week to show', () => {
        expect(
            stepped(
                'week',
                { kind: 'refused', reason: 'x', body: {} },
                { ...context, week: null },
            ).view,
        ).toEqual({ step: 'problem', reason: 'failed' });
    });
});
