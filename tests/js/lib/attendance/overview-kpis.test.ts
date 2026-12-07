import { describe, expect, it } from 'vitest';
import { overviewKpis } from '@/lib/attendance/overview-kpis';
import type { OverviewKpiInput } from '@/lib/attendance/overview-kpis';

const input: OverviewKpiInput = {
    over: true,
    counts: {
        all: 180,
        pending: 105,
        disputed: 1,
        confirmed: 74,
        away: 0,
        at_risk: 6,
    },
    canManage: true,
    pendingCorrections: 3,
    offlineNeedsReview: 8,
    hours: { ordinaryMinutes: 7200, overtimeMinutes: 9240, restDayMinutes: 0 },
    overtimeCap: { near: 0, over: 0 },
};

describe('overviewKpis: what waits for RH', () => {
    it('adds the corrections, the marks without a connection and the objections, each a part of its bar', () => {
        const { resolve } = overviewKpis(input);

        expect(resolve.total).toBe(12);
        expect(resolve.note).toBe('Esperan una decisión tuya.');
        expect(resolve.parts).toEqual([
            {
                key: 'corrections',
                label: '3 correcciones de día',
                percent: '25',
                tone: 'bg-primary',
            },
            {
                key: 'offline',
                label: '8 marcas sin conexión',
                percent: '67',
                tone: 'bg-risk-medio',
            },
            {
                key: 'disputed',
                label: '1 objeción',
                percent: '8',
                tone: 'bg-risk-alto',
            },
        ]);
    });

    it('leaves out of the bar what has none, and says so when nothing waits', () => {
        const { resolve } = overviewKpis({
            ...input,
            counts: { ...input.counts, disputed: 0 },
            pendingCorrections: 0,
            offlineNeedsReview: 0,
        });

        expect(resolve.total).toBe(0);
        expect(resolve.note).toBe('Nada espera una decisión tuya.');
        expect(resolve.parts).toEqual([]);
    });

    it('speaks of one in the singular', () => {
        const { parts } = overviewKpis({
            ...input,
            counts: { ...input.counts, disputed: 2 },
            pendingCorrections: 1,
            offlineNeedsReview: 1,
        }).resolve;

        expect(parts.map((part) => part.label)).toEqual([
            '1 corrección de día',
            '1 marca sin conexión',
            '2 objeciones',
        ]);
    });
});

describe('overviewKpis: the weeks confirmed', () => {
    it('reads how many of all and their share, and that silence is no conformity', () => {
        const { confirmed } = overviewKpis(input);

        expect(confirmed).toEqual({
            value: '74 de 180',
            done: 74,
            all: 180,
            note: '41 %. El silencio no cuenta como conformidad.',
        });
    });

    it('tells a week in course that it is confirmed once Sunday ends', () => {
        expect(overviewKpis({ ...input, over: false }).confirmed.note).toBe(
            'Cada persona confirma su semana cuando termina el domingo.',
        );
    });
});

describe('overviewKpis: who decides', () => {
    it('tells whoever manages that the decisions are theirs', () => {
        expect(overviewKpis(input).resolve.label).toBe('Por resolver');
    });

    it("tells whoever only reads that what waits is RH's to decide, offering them nothing to resolve", () => {
        const viewer = { ...input, canManage: false };

        expect(overviewKpis(viewer).resolve).toMatchObject({
            label: 'Pendientes de RH',
            note: 'Esperan una decisión de RH.',
        });
        expect(
            overviewKpis({
                ...viewer,
                counts: { ...input.counts, disputed: 0 },
                pendingCorrections: 0,
                offlineNeedsReview: 0,
            }).resolve.note,
        ).toBe('Nada espera una decisión de RH.');
    });
});

describe('overviewKpis: the people away all week (#240)', () => {
    it('counts the weeks confirmed among those with a week to answer, and says who was away', () => {
        const { confirmed } = overviewKpis({
            ...input,
            counts: { ...input.counts, pending: 100, away: 5 },
        });

        expect(confirmed).toEqual({
            value: '74 de 175',
            done: 74,
            all: 175,
            note: '42 %. 5 personas ausentes no tienen semana que responder. El silencio no cuenta como conformidad.',
        });
    });

    it('speaks of one away in the singular', () => {
        expect(
            overviewKpis({
                ...input,
                counts: { ...input.counts, pending: 104, away: 1 },
            }).confirmed.note,
        ).toBe(
            '41 %. 1 persona ausente no tiene semana que responder. El silencio no cuenta como conformidad.',
        );
    });
});

describe('overviewKpis: the overtime', () => {
    it('reads the overtime, who is near or over a limit and the hours split in ordinary and extra', () => {
        const { overtime } = overviewKpis(input);

        expect(overtime.value).toBe('154 h');
        expect(overtime.note).toBe(
            '6 personas cerca o por encima de un tope legal',
        );
        expect(overtime.parts).toEqual([
            {
                key: 'ordinary',
                label: '120 h ordinarias',
                percent: '44',
                tone: 'bg-primary',
            },
            {
                key: 'overtime',
                label: '154 h extra',
                percent: '56',
                tone: 'bg-risk-medio',
            },
        ]);
    });

    it('says nobody is near a limit, in the singular for one, and draws no bar without hours', () => {
        const none = overviewKpis({
            ...input,
            counts: { ...input.counts, at_risk: 0 },
            hours: {
                ordinaryMinutes: 0,
                overtimeMinutes: 0,
                restDayMinutes: 0,
            },
        }).overtime;

        expect(none.value).toBe('0 h');
        expect(none.note).toBe('Nadie cerca de un tope legal.');
        expect(none.parts).toEqual([]);
        expect(
            overviewKpis({ ...input, counts: { ...input.counts, at_risk: 1 } })
                .overtime.note,
        ).toBe('1 persona cerca o por encima de un tope legal');
    });
});

describe('overviewKpis: the hours worked on a rest day (criterio 2.9)', () => {
    it('draws them apart in the bar of the hours, only when somebody worked one', () => {
        const { overtime } = overviewKpis({
            ...input,
            hours: {
                ordinaryMinutes: 7200,
                overtimeMinutes: 9240,
                restDayMinutes: 360,
            },
        });

        expect(overtime.value).toBe('154 h');
        expect(overtime.parts).toEqual([
            {
                key: 'ordinary',
                label: '120 h ordinarias',
                percent: '43',
                tone: 'bg-primary',
            },
            {
                key: 'overtime',
                label: '154 h extra',
                percent: '55',
                tone: 'bg-risk-medio',
            },
            {
                key: 'rest_day',
                label: '6 h en descanso',
                percent: '2',
                tone: 'bg-chart-4',
            },
        ]);
        expect(
            overviewKpis(input).overtime.parts.map((part) => part.key),
        ).toEqual(['ordinary', 'overtime']);
    });
});

describe('overviewKpis: the weekly cap of overtime', () => {
    it('says apart who is near the cap and who went over it', () => {
        const note = (near: number, over: number) =>
            overviewKpis({ ...input, overtimeCap: { near, over } }).overtime
                .note;

        expect(note(6, 1)).toBe(
            '6 personas cerca del tope semanal · 1 lo rebasó',
        );
        expect(note(1, 0)).toBe('1 persona cerca del tope semanal');
        expect(note(0, 2)).toBe('2 lo rebasaron');
    });
});
