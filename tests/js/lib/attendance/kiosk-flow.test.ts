import { describe, expect, it } from 'vitest';
import {
    confirmHelp,
    dayLine,
    flagText,
    greeting,
    idleSeconds,
    kioskProblem,
    markedTitle,
    markRefusal,
    weekDetail,
    weekRefusal,
} from '@/lib/attendance/kiosk-flow';

describe('greeting', () => {
    it('greets by the hour of the center, with the whole name the PIN opened', () => {
        expect(greeting(5, 'Ana López')).toBe('Buenos días, Ana López.');
        expect(greeting(11, 'Ana López')).toBe('Buenos días, Ana López.');
        expect(greeting(12, 'Ana López')).toBe('Buenas tardes, Ana López.');
        expect(greeting(18, 'Ana López')).toBe('Buenas tardes, Ana López.');
        expect(greeting(19, 'Ana López')).toBe('Buenas noches, Ana López.');
        expect(greeting(4, 'Ana López')).toBe('Buenas noches, Ana López.');
    });
});

describe('dayLine', () => {
    it('says the last mark of the day and its time, or that there is none yet', () => {
        expect(dayLine([])).toBe('Hoy aún no marca.');
        expect(dayLine([{ type: 'start', time: '07:58' }])).toBe(
            'Entró a las 07:58.',
        );
        expect(
            dayLine([
                { type: 'start', time: '07:58' },
                { type: 'break_start', time: '13:00' },
            ]),
        ).toBe('Salió a comer a las 13:00.');
        expect(dayLine([{ type: 'break_end', time: '14:00' }])).toBe(
            'Regresó de comer a las 14:00.',
        );
        expect(dayLine([{ type: 'end', time: '17:02' }])).toBe(
            'Salió a las 17:02.',
        );
        expect(dayLine([{ type: 'other', time: '17:02' }])).toBe(
            'Su última marca fue a las 17:02.',
        );
    });
});

describe('markedTitle', () => {
    it('names the mark taken, in its gender, with its time', () => {
        expect(markedTitle('start', '07:58')).toBe(
            'Entrada registrada · 07:58',
        );
        expect(markedTitle('break_start', '13:00')).toBe(
            'Salida a comer registrada · 13:00',
        );
        expect(markedTitle('break_end', '14:00')).toBe(
            'Regreso de comer registrado · 14:00',
        );
        expect(markedTitle('end', '17:00')).toBe('Salida registrada · 17:00');
        expect(markedTitle('x', '17:00')).toBe('Marca registrada · 17:00');
    });
});

describe('flagText', () => {
    it("says where the mark was taken: at the center, of visit, or away from the person's center", () => {
        expect(flagText(null)).toBe(
            'Con su gafete y su PIN, en la tableta de este centro.',
        );
        expect(flagText('visit')).toContain('De visita');
        expect(flagText('away_center')).toContain('Fuera de su centro');
    });
});

describe('kioskProblem', () => {
    it('says every badge or PIN that fails the same, and the way out', () => {
        expect(kioskProblem('not_recognized')).toEqual({
            title: 'No reconocimos ese gafete con ese PIN',
            text: expect.stringContaining('Recursos Humanos'),
        });
    });

    it('says the screen only marks with a connection, and what to do instead', () => {
        expect(kioskProblem('offline').text).toContain('hoja de contingencia');
        expect(kioskProblem('offline').text).toContain('corrección');
    });

    it.each(['mismatch', 'throttled', 'failed', 'start_over', 'anything'])(
        'has words for %s',
        (reason) => {
            expect(kioskProblem(reason).title).not.toBe('');
            expect(kioskProblem(reason).text).not.toBe('');
        },
    );

    it('explains why the badge and PIN are asked again', () => {
        expect(kioskProblem('start_over').text).toContain('minuto y medio');
    });

    it('promises to keep nothing by itself: only a reason written and kept is said so (the step adds it)', () => {
        expect(kioskProblem('start_over').text).not.toContain('se conserva');
    });
});

describe('markRefusal', () => {
    it('says why a mark was not taken, as Marcar does', () => {
        expect(markRefusal('day_already_open')).toBe('Ya marcó su entrada.');
    });

    it('says a screen of another center cannot take the mark, without a phone in the way out', () => {
        expect(markRefusal('other_center')).toContain('otro centro');
        expect(markRefusal('other_center')).not.toContain('teléfono');
    });
});

describe('weekRefusal', () => {
    it('says why a week was not answered, as «Mi semana» does', () => {
        expect(weekRefusal('week_changed')).toContain('Revísela de nuevo');
    });

    it('sends the person to Recursos Humanos for the days without cover: the tablet asks no corrections', () => {
        expect(weekRefusal('uncovered_days')).toContain('Recursos Humanos');
        expect(weekRefusal('uncovered_days')).not.toContain(
            'Pida una corrección',
        );
    });
});

describe('idleSeconds', () => {
    it('rests the greeting after 15 s, the week after 30 s and the receipt after 5 s', () => {
        expect(idleSeconds('greeting', false)).toBe(15);
        expect(idleSeconds('week', false)).toBe(30);
        expect(idleSeconds('marked', false)).toBe(5);
    });

    it('never cuts whoever is writing why they disagree: their ticket lasts 90 s', () => {
        expect(idleSeconds('week', true)).toBe(90);
    });

    it('rests every other step too, so a typed badge or a half PIN never stays', () => {
        expect(idleSeconds('badge', false)).toBe(30);
        expect(idleSeconds('pin', false)).toBe(30);
        expect(idleSeconds('problem', false)).toBe(30);
        expect(idleSeconds('agreement', false)).toBe(90);
    });

    it('never rests the screen at rest', () => {
        expect(idleSeconds('rest', false)).toBe(null);
    });
});

describe('confirmHelp', () => {
    const week = {
        status: 'pending',
        canConfirm: false,
        blocked: 'uncovered_days',
        uncoveredDays: ['2026-11-04'],
    };

    it('names the days without cover and who can cover them, since the tablet asks no corrections', () => {
        expect(confirmHelp(week)).toBe(
            'Falta el miércoles 4 de noviembre. Le faltan marcas de días que le tocaba trabajar. Pida a Recursos Humanos la marca que falta o, si no trabajó, que registre su ausencia como permiso.',
        );
    });

    it('points to the reason above when the day is open or there are no marks', () => {
        expect(
            confirmHelp({ ...week, blocked: 'day_open', uncoveredDays: [] }),
        ).toBe('Podrá confirmarla cuando se resuelva lo que dice arriba.');
    });

    it('says nothing when the week can be confirmed or is not waiting for an answer', () => {
        expect(confirmHelp({ ...week, canConfirm: true })).toBe(null);
        expect(confirmHelp({ ...week, status: 'confirmed' })).toBe(null);
    });
});

describe('weekDetail', () => {
    const week = {
        status: 'pending',
        answeredAt: null,
        blocked: 'uncovered_days',
    };

    it('says a week with days without cover cannot be confirmed yet, without sending the person to a phone', () => {
        expect(weekDetail(week)).toBe(
            'No la puede confirmar todavía: le faltan marcas de días que le tocaba trabajar.',
        );
    });

    it('says the rest as «Mi semana» does', () => {
        expect(weekDetail({ ...week, blocked: null })).toBe(
            'Revise su semana. Si está bien, confírmela; si no, diga qué no está bien.',
        );
        expect(weekDetail({ ...week, status: 'open' })).toBe(
            'Podrá confirmarla u objetarla cuando termine el domingo.',
        );
    });
});
