import { describe, expect, it } from 'vitest';
import { approvalBadge } from '@/lib/attendance/overtime-approval';
import { weekView } from '@/lib/attendance/week';
import { dayNeedsLook } from '@/lib/attendance/week-fold';

const day = {
    date: '2026-11-02',
    marks: [],
    workedMinutes: 660,
    scheduledMinutes: 480,
    overtimeMinutes: 180,
};

const week = (overtimeApproval: unknown) => ({
    name: 'Ana López',
    week: { start: '2026-11-02', end: '2026-11-08' },
    status: 'pending',
    digest: 'a'.repeat(64),
    blocked: null,
    uncoveredDays: [],
    days: [{ ...day, overtimeApproval }],
    requests: [],
    summary: {
        ordinaryMinutes: 480,
        overtimeMinutes: 180,
        doubleMinutes: 180,
        tripleMinutes: 0,
        restDayMinutes: 0,
        flags: [],
    },
    previousUrl: '/me/acme/week/2026-10-26',
});

describe('the authorization of a day with overtime in «Mi semana»', () => {
    it("keeps its state and RH's reason, and none when the server sends none", () => {
        expect(
            weekView(week({ status: 'not_authorized', reason: 'No se pidió.' }))
                ?.days[0]?.overtimeApproval,
        ).toEqual({ status: 'not_authorized', reason: 'No se pidió.' });
        expect(
            weekView(week({ status: 'pending', reason: null }))?.days[0]
                ?.overtimeApproval,
        ).toEqual({ status: 'pending', reason: null });
        expect(weekView(week(null))?.days[0]?.overtimeApproval).toBeUndefined();
    });

    it('reads nothing it does not know as a state', () => {
        expect(
            weekView(week({ status: 'approved', reason: 'x' }))?.days[0]
                ?.overtimeApproval,
        ).toBeUndefined();
        expect(
            weekView(week({ status: 'authorized', reason: 4 }))?.days[0]
                ?.overtimeApproval,
        ).toEqual({ status: 'authorized', reason: null });
        expect(
            weekView(week('authorized'))?.days[0]?.overtimeApproval,
        ).toBeUndefined();
    });

    it('names each state as the board does', () => {
        expect(approvalBadge('pending')).toEqual({
            label: 'Extra por autorizar',
            variant: 'warning',
        });
        expect(approvalBadge('authorized')).toEqual({
            label: 'Extra autorizado',
            variant: 'success',
        });
        expect(approvalBadge('not_authorized')).toEqual({
            label: 'Extra no autorizado',
            variant: 'destructive',
        });
    });

    it('opens the day by itself while it has an authorization to tell', () => {
        const told = weekView(week({ status: 'authorized', reason: null }))
            ?.days[0];
        const none = weekView(week(null))?.days[0];

        expect(told === undefined ? null : dayNeedsLook(told)).toBe(true);
        expect(none === undefined ? null : dayNeedsLook(none)).toBe(false);
    });
});
