import { describe, expect, it } from 'vitest';
import { supportFacts } from '@/lib/attendance/correction-support';
import type { CorrectionSupport } from '@/types';

const support = (
    overrides: Partial<CorrectionSupport> = {},
): CorrectionSupport => ({
    schedule: { start: '08:00', minutes: 480 },
    pattern: { weeks: 4, days: 4, earliest: '16:28', latest: '16:41' },
    notAccepted: [],
    previous: { month: '2026-11', total: 0, sameType: 0 },
    askedAfterHours: 16,
    ...overrides,
});

const texts = (value: CorrectionSupport, type = 'end') =>
    supportFacts(value, type, '2026-11-24').map((fact) => fact.text);

describe('supportFacts', () => {
    it('says the schedule of that day, the pattern of the same weekday, the requests before and how late it was asked', () => {
        expect(texts(support())).toEqual([
            'Su horario ese día: entra a las 08:00, 8 h.',
            'Los últimos 4 martes salió entre las 16:28 y las 16:41.',
            'Es su primera solicitud en noviembre.',
            'La pidió 16 horas después.',
        ]);
    });

    it('says a schedule without a start time, a rest day, and nothing without a schedule', () => {
        expect(
            texts(support({ schedule: { start: null, minutes: 450 } }))[0],
        ).toBe('Su horario ese día: 7 h 30 min, sin hora de entrada.');
        expect(
            texts(support({ schedule: { start: null, minutes: 0 } }))[0],
        ).toBe('Ese día descansa según su horario.');
        expect(texts(support({ schedule: null })).slice(0, 2)).toEqual([
            'Ese día no tenía horario fijado; se cuenta con 8 h.',
            'Los últimos 4 martes salió entre las 16:28 y las 16:41.',
        ]);
    });

    it('says on how many of the weekdays it happened, one time, or none, with the verb of the mark asked', () => {
        expect(
            texts(
                support({
                    pattern: {
                        weeks: 4,
                        days: 3,
                        earliest: '07:52',
                        latest: '08:04',
                    },
                }),
                'start',
            )[1],
        ).toBe('3 de los últimos 4 martes entró entre las 07:52 y las 08:04.');
        expect(
            texts(
                support({
                    pattern: {
                        weeks: 4,
                        days: 1,
                        earliest: '13:00',
                        latest: '13:00',
                    },
                }),
                'break_start',
            )[1],
        ).toBe('1 de los últimos 4 martes salió a comer a las 13:00.');
        expect(
            texts(
                support({
                    pattern: {
                        weeks: 4,
                        days: 0,
                        earliest: null,
                        latest: null,
                    },
                }),
                'break_end',
            )[1],
        ).toBe(
            'Los últimos 4 martes no hay marcas de regreso de comer en su registro.',
        );
    });

    it('names the weekday in plural for Saturdays and Sundays', () => {
        expect(
            supportFacts(support(), 'end', '2026-11-28').map(
                (fact) => fact.text,
            )[1],
        ).toBe('Los últimos 4 sábados salió entre las 16:28 y las 16:41.');
    });
});

describe('supportFacts, around the request', () => {
    it('tells each delivery of the phone that day that was not accepted, and why', () => {
        expect(
            texts(
                support({
                    notAccepted: [
                        {
                            type: 'end',
                            time: '16:31',
                            reason: 'sequence_conflict',
                        },
                    ],
                }),
            ),
        ).toContain(
            'Ese día su teléfono intentó entregar una salida de las 16:31 y no se aceptó: la marca no cabía en el orden de su día.',
        );
    });

    it('counts the requests before this one, of any type and of this one', () => {
        expect(
            texts(
                support({
                    previous: { month: '2026-11', total: 1, sameType: 0 },
                }),
            ),
        ).toContain(
            'Antes de esta pidió 1 solicitud en noviembre, ninguna de salida.',
        );
        expect(
            texts(
                support({
                    previous: { month: '2026-12', total: 3, sameType: 2 },
                }),
            ),
        ).toContain(
            'Antes de esta pidió 3 solicitudes en diciembre, 2 de salida.',
        );
    });

    it('says how many hours after it asked, or that it was within the hour', () => {
        expect(texts(support({ askedAfterHours: 1 })).at(-1)).toBe(
            'La pidió 1 hora después.',
        );
        expect(texts(support({ askedAfterHours: 0 })).at(-1)).toBe(
            'La pidió en menos de una hora.',
        );
    });
});
