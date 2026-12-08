import { describe, expect, it } from 'vitest';
import {
    answerOf,
    matchPreset,
    personHours,
    hasDayInProgress,
    isWarning,
    personNotices,
    personRibbon,
} from '@/lib/attendance/report-person';
import type { ReportDay, ReportPreset } from '@/types';

const day = (overrides: Partial<ReportDay> = {}): ReportDay => ({
    date: '2026-11-02',
    start: '08:00',
    end: '17:00',
    endDate: '2026-11-02',
    breakMinutes: 0,
    workedMinutes: 540,
    ordinaryMinutes: 480,
    doubleMinutes: 60,
    tripleMinutes: 0,
    restDayMinutes: 0,
    evidence: 'Fuerte',
    corrections: [],
    confirmation: 'confirmado',
    flags: [],
    ...overrides,
});

describe('personRibbon', () => {
    it('puts each day on its weekday, Monday first, with its overtime', () => {
        const ribbon = personRibbon([
            day({ date: '2026-11-02' }),
            day({
                date: '2026-11-08',
                workedMinutes: 780,
                doubleMinutes: 120,
                tripleMinutes: 60,
            }),
        ]);

        expect(ribbon).toEqual([
            { worked: 540, overtime: 60 },
            { worked: 0, overtime: 0 },
            { worked: 0, overtime: 0 },
            { worked: 0, overtime: 0 },
            { worked: 0, overtime: 0 },
            { worked: 0, overtime: 0 },
            { worked: 780, overtime: 180 },
        ]);
    });

    it('is a week only when every day falls in the same Monday to Sunday', () => {
        expect(
            personRibbon([
                day({ date: '2026-11-08' }),
                day({ date: '2026-11-09' }),
            ]),
        ).toBeNull();
        expect(
            personRibbon([
                day({ date: '2026-11-02' }),
                day({ date: '2026-11-08' }),
            ]),
        ).not.toBeNull();
    });

    it('has no ribbon for a person without days', () => {
        expect(personRibbon([])).toBeNull();
    });
});

describe('personHours', () => {
    it('adds the hours worked and apart the overtime', () => {
        expect(personHours([day(), day({ date: '2026-11-03' })])).toEqual({
            total: '18 h',
            extra: '2 h extra',
        });
    });

    it('says «Sin horas» when nothing was worked (a day with no end)', () => {
        expect(
            personHours([
                day({
                    workedMinutes: 0,
                    ordinaryMinutes: 0,
                    doubleMinutes: 0,
                    end: null,
                }),
            ]),
        ).toEqual({ total: 'Sin horas', extra: null });
    });
});

describe('personNotices', () => {
    it('lists each distinct flag once, in the order they appear', () => {
        const notices = personNotices([
            day({ flags: ['Sin marca de fin', 'Más de 12 h'] }),
            day({ flags: ['Sin marca de fin'] }),
            day({ flags: [] }),
        ]);

        expect(notices).toEqual(['Sin marca de fin', 'Más de 12 h']);
    });

    it('leaves out «De visita en …»: marking in a center enabled for the person informs, whatever the center', () => {
        expect(isWarning('De visita en Oficinas Tijuana')).toBe(false);
        expect(
            personNotices([
                day({
                    flags: [
                        'De visita en Planta Sur y Oficinas',
                        'Sin marca de fin',
                    ],
                }),
            ]),
        ).toEqual(['Sin marca de fin']);
    });

    it('leaves out «Regresó a trabajar»: a return to work after closing the day informs (criterio 5.2)', () => {
        expect(isWarning('Regresó a trabajar')).toBe(false);
        expect(
            personNotices([
                day({ flags: ['Regresó a trabajar', 'Sin marca de fin'] }),
            ]),
        ).toEqual(['Sin marca de fin']);
    });

    it('has none for a person without flags', () => {
        expect(personNotices([day()])).toEqual([]);
    });

    it("leaves out «Marcó en campo»: marking in the field is the center's mode, not a warning", () => {
        expect(isWarning('Marcó en campo')).toBe(false);
        expect(
            personNotices([
                day({ flags: ['Marcó en campo', 'Sin marca de fin'] }),
            ]),
        ).toEqual(['Sin marca de fin']);
    });

    it('leaves out «En curso»: a day still going is not a warning, but keeps the real ones beside it', () => {
        expect(personNotices([day({ flags: ['En curso'] })])).toEqual([]);
        expect(
            personNotices([
                day({ flags: ['En curso'] }),
                day({ flags: ['Sin marca de fin'] }),
            ]),
        ).toEqual(['Sin marca de fin']);
    });
});

describe('isWarning', () => {
    it('is true for every flag but «En curso»', () => {
        expect(isWarning('Sin marca de fin')).toBe(true);
        expect(isWarning('En curso')).toBe(false);
    });

    it('is false for a mark made without a connection and one RH verified, true for one that waits for RH', () => {
        expect(
            isWarning('Marcó sin conexión (firmó con su llave de acceso)'),
        ).toBe(false);
        expect(isWarning('Marca sin conexión verificada por RH')).toBe(false);
        expect(isWarning('Con marcas sin conexión por verificar')).toBe(true);
    });
});

describe('hasDayInProgress', () => {
    it('is true when any day is still going', () => {
        expect(hasDayInProgress([day(), day({ flags: ['En curso'] })])).toBe(
            true,
        );
        expect(hasDayInProgress([day({ flags: ['Sin marca de fin'] })])).toBe(
            false,
        );
    });
});

describe('answerOf', () => {
    it("is the worst answer of the person's weeks: objected, then unanswered, then confirmed", () => {
        const confirmed = day({ confirmation: 'confirmado' });
        const silent = day({ confirmation: 'sin confirmar' });
        const objected = day({ confirmation: 'objetada' });

        expect(answerOf([confirmed, confirmed])).toBe('confirmado');
        expect(answerOf([confirmed, silent])).toBe('sin confirmar');
        expect(answerOf([silent, objected, confirmed])).toBe('objetada');
        expect(answerOf([objected, silent])).toBe('objetada');
    });

    it('has the silence of no days: not confirmed', () => {
        expect(answerOf([])).toBe('sin confirmar');
    });

    it('has no answer for whoever was only away, in weeks nobody had to answer', () => {
        const away = day({ confirmation: '' });

        expect(answerOf([away, away])).toBe('');
        expect(answerOf([away, day({ confirmation: 'confirmado' })])).toBe(
            'confirmado',
        );
    });
});

describe('matchPreset', () => {
    const presets: ReportPreset[] = [
        {
            key: 'this-week',
            label: 'Esta semana',
            from: '2026-11-09',
            to: '2026-11-09',
        },
        {
            key: 'last-week',
            label: 'Semana pasada',
            from: '2026-11-02',
            to: '2026-11-08',
        },
    ];

    it('finds the preset whose two dates are the period', () => {
        expect(matchPreset(presets, '2026-11-02', '2026-11-08')).toBe(
            'last-week',
        );
        expect(matchPreset(presets, '2026-11-09', '2026-11-09')).toBe(
            'this-week',
        );
    });

    it('is «other» when only one date matches', () => {
        expect(matchPreset(presets, '2026-11-02', '2026-11-09')).toBe('other');
        expect(matchPreset(presets, '2026-11-03', '2026-11-08')).toBe('other');
    });
});

describe('a person with days apart', () => {
    it('names the hours on a rest day in their total, as their week in the overview does', () => {
        expect(
            personHours([
                day({
                    workedMinutes: 480,
                    ordinaryMinutes: 0,
                    doubleMinutes: 0,
                    restDayMinutes: 480,
                }),
            ]),
        ).toEqual({ total: '8 h', extra: '8 h en descanso' });
    });

    it('marks on the ribbon the days they were away and did not work', () => {
        const ribbon = personRibbon([
            day({
                date: '2026-11-02',
                workedMinutes: 0,
                ordinaryMinutes: 0,
                doubleMinutes: 0,
                absence: 'vacation',
            }),
            day({ date: '2026-11-03', absence: 'vacation' }),
        ]);

        expect(ribbon?.map((entry) => entry.absent === true)).toEqual([
            true,
            false,
            false,
            false,
            false,
            false,
            false,
        ]);
    });
});
