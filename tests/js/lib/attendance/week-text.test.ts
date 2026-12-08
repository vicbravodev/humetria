import { describe, expect, it } from 'vitest';
import {
    confirmBlock,
    confirmBlockText,
    dayTitle,
    duration,
    statusText,
    weekFeedback,
    weekNotices,
    weekTitle,
} from '@/lib/attendance/week-text';
import type { WeekDay, WeekView } from '@/lib/attendance/week';

const day: WeekDay = {
    date: '2026-11-02',
    marks: [],
    workedMinutes: 480,
    scheduledMinutes: 480,
    overtimeMinutes: 0,
    restDay: false,
    missingEnd: false,
    uncovered: false,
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
    days: [day],
    requests: [],
    summary: {
        ordinaryMinutes: 480,
        overtimeMinutes: 0,
        doubleMinutes: 0,
        tripleMinutes: 0,
        restDayMinutes: 0,
        flags: [],
    },
    confirmUrl: null,
    disputeUrl: null,
    previousUrl: '/me/acme/week/2026-10-26',
    nextUrl: null,
};

describe('duration', () => {
    it.each([
        [0, '0 h'],
        [45, '45 min'],
        [480, '8 h'],
        [510, '8 h 30 min'],
        [1, '1 min'],
    ])('words %i minutes as %s', (minutes, text) => {
        expect(duration(minutes)).toBe(text);
    });
});

describe('dates', () => {
    it('names a day', () => {
        expect(dayTitle('2026-11-02')).toBe('Lunes 2 de noviembre');
        expect(dayTitle('2026-11-08')).toBe('Domingo 8 de noviembre');
    });

    it('names a week in one month, across two and across two years', () => {
        expect(weekTitle('2026-11-02', '2026-11-08')).toBe(
            'Del 2 al 8 de noviembre de 2026',
        );
        expect(weekTitle('2026-10-26', '2026-11-01')).toBe(
            'Del 26 de octubre al 1 de noviembre de 2026',
        );
        expect(weekTitle('2026-12-28', '2027-01-03')).toBe(
            'Del 28 de diciembre de 2026 al 3 de enero de 2027',
        );
    });
});

describe('statusText', () => {
    it.each([
        {
            status: 'pending',
            answeredAt: null,
            label: 'Sin confirmar',
            detail: 'Revise su semana',
        },
        {
            status: 'confirmed',
            answeredAt: '2026-11-11 12:05',
            label: 'Confirmada',
            detail: 'La confirmó el miércoles 11 de noviembre a las 12:05.',
        },
        {
            status: 'disputed',
            answeredAt: '2026-11-10 09:30',
            label: 'Objetada',
            detail: 'La objetó el martes 10 de noviembre a las 09:30.',
        },
        {
            status: 'open',
            answeredAt: null,
            label: 'En curso',
            detail: 'cuando termine el domingo',
        },
    ])('words $status', ({ status, answeredAt, label, detail }) => {
        const text = statusText({ ...week, status, answeredAt });

        expect(text.label).toBe(label);
        expect(text.detail).toContain(detail);
    });
});

describe('statusText of a week that cannot be confirmed yet', () => {
    it.each([
        ['day_open', 'cuando marque su salida'],
        ['no_marks', 'no tiene marcas suyas'],
    ])('says why for %s', (blocked, detail) => {
        expect(statusText({ ...week, blocked }).detail).toContain(detail);
    });
});

describe('weekNotices', () => {
    it('says nothing of a week within the limits', () => {
        expect(weekNotices(week)).toEqual([]);
    });

    it('names each day with no end, the triple overtime and each limit broken, in plain Spanish', () => {
        expect(
            weekNotices({
                ...week,
                days: [{ ...day, date: '2026-11-03', missingEnd: true }],
                summary: {
                    ...week.summary,
                    tripleMinutes: 90,
                    flags: [
                        'day_over_12_hours',
                        'daily_overtime_over_4',
                        'overtime_days_over_4',
                        'triple_cap_exceeded',
                        'unknown',
                    ],
                },
            }),
        ).toEqual([
            'El martes 3 de noviembre quedó sin salida marcada.',
            'Rebasó el tope de horas extra de la semana: 1 h 30 min se pagan al triple.',
            'Un día pasó de 12 horas de trabajo.',
            'Un día tuvo más de 4 horas extra.',
            'Tuvo horas extra en más de 4 días de la semana.',
            'Las horas extra al triple pasaron de 4 en la semana.',
        ]);
    });
});

describe('weekFeedback', () => {
    it('says why the last action failed, or what it did', () => {
        expect(weekFeedback('No se pudo.', 'Llegó.')).toEqual({
            kind: 'error',
            text: 'No se pudo.',
        });
        expect(weekFeedback(null, 'Llegó.')).toEqual({
            kind: 'done',
            text: 'Llegó.',
        });
        expect(weekFeedback(null, null)).toBeNull();
    });
});

describe('confirmBlock', () => {
    it('is nothing without a block, and nothing for a block that is not about days without cover', () => {
        expect(confirmBlock(week)).toBeNull();
        expect(confirmBlock({ ...week, blocked: 'day_open' })).toBeNull();
        expect(confirmBlock({ ...week, blocked: 'no_marks' })).toBeNull();
    });

    it('names the days without cover with their title', () => {
        expect(
            confirmBlock({
                ...week,
                blocked: 'uncovered_days',
                uncoveredDays: ['2026-11-04'],
            }),
        ).toEqual({
            reason: 'uncovered_days',
            dates: ['Miércoles 4 de noviembre'],
        });
        expect(
            confirmBlock({
                ...week,
                blocked: 'uncovered_days',
                uncoveredDays: ['2026-11-04', '2026-11-05', '2026-11-06'],
            })?.dates,
        ).toEqual([
            'Miércoles 4 de noviembre',
            'Jueves 5 de noviembre',
            'Viernes 6 de noviembre',
        ]);
    });
});

describe('confirmBlock, with marks that wait in the phone', () => {
    it('is the marks that wait when any do, and it wins over the days without cover', () => {
        expect(confirmBlock(week, 1)).toEqual({
            reason: 'queued_marks',
            dates: [],
        });
        expect(
            confirmBlock(
                {
                    ...week,
                    blocked: 'uncovered_days',
                    uncoveredDays: ['2026-11-04'],
                },
                3,
            )?.reason,
        ).toBe('queued_marks');
    });

    it('is as before with none waiting', () => {
        expect(confirmBlock(week, 0)).toBeNull();
        expect(
            confirmBlock(
                {
                    ...week,
                    blocked: 'uncovered_days',
                    uncoveredDays: ['2026-11-04'],
                },
                0,
            )?.reason,
        ).toBe('uncovered_days');
    });

    it('says what to do in the line under the button', () => {
        expect(confirmBlockText({ reason: 'queued_marks', dates: [] })).toBe(
            'Tiene marcas sin enviar en este teléfono. Abra la app con internet para enviarlas antes de confirmar.',
        );
    });
});

describe('confirmBlockText', () => {
    it.each([
        [['Miércoles 4 de noviembre'], 'Falta el miércoles 4 de noviembre'],
        [
            ['Miércoles 4 de noviembre', 'Jueves 5 de noviembre'],
            'Faltan el miércoles 4 de noviembre y el jueves 5 de noviembre',
        ],
        [
            [
                'Miércoles 4 de noviembre',
                'Jueves 5 de noviembre',
                'Viernes 6 de noviembre',
            ],
            'Faltan el miércoles 4 de noviembre, el jueves 5 de noviembre y el viernes 6 de noviembre',
        ],
    ])(
        'says what is missing, one day or several, as «usted»: %j',
        (dates, text) => {
            expect(confirmBlockText({ reason: 'uncovered_days', dates })).toBe(
                text,
            );
        },
    );
});

describe('statusText of a week with days without cover', () => {
    it('says what to do: a correction or a leave RH records', () => {
        const text = statusText({
            status: 'pending',
            answeredAt: null,
            blocked: 'uncovered_days',
        });

        expect(text.label).toBe('Sin confirmar');
        expect(text.detail).toContain('corrección');
        expect(text.detail).toContain('Recursos Humanos');
    });
});
