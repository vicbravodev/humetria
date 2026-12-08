import { describe, expect, it } from 'vitest';
import { confirmText } from '@/lib/attendance/punch-confirm';

const RH = 'Si vuelve a entrar hoy, Recursos Humanos lo revisará.';
const BACK = 'Si va a regresar, toque «No, volver».';

describe('confirmText', () => {
    it('asks the end before the day is complete: «¿Terminar su jornada?», with how much is done for the person of the session (board 3)', () => {
        expect(
            confirmText('end', { workedMinutes: 190, scheduledMinutes: 480 }),
        ).toEqual({
            title: '¿Terminar su jornada?',
            text: `Lleva 3 h 10 min de 8 h. ${RH}`,
            yes: 'Sí, marcar salida',
        });
        expect(
            confirmText('end', { workedMinutes: 45, scheduledMinutes: null })
                .text,
        ).toBe(`Lleva 45 min. ${RH}`);
    });

    it('tells a phone that only knows the name no hours (board 2)', () => {
        expect(confirmText('end', null)).toEqual({
            title: '¿Terminar su jornada?',
            text: `Todavía no completa su jornada. ${RH}`,
            yes: 'Sí, marcar salida',
        });
    });

    it('asks the end from the meal as the end of the day, the most common slip (board 3)', () => {
        expect(
            confirmText(
                'end',
                { workedMinutes: 298, scheduledMinutes: 480 },
                true,
            ),
        ).toEqual({
            title: '¿Terminar su jornada?',
            text: `Está en su comida y lleva 4 h 58 min de 8 h. ${BACK}`,
            yes: 'Sí, terminar mi jornada',
        });
        expect(confirmText('end', null, true).text).toBe(
            `Está en su comida. ${BACK}`,
        );
    });

    it('asks another break as a break', () => {
        expect(confirmText('break_start', null)).toEqual({
            title: '¿Tomar otra pausa?',
            text: 'Todavía no completa su jornada.',
            yes: 'Sí, tomar otra pausa',
        });
        expect(
            confirmText('break_start', {
                workedMinutes: 190,
                scheduledMinutes: 480,
            }).text,
        ).toBe('Lleva 3 h 10 min de 8 h.');
    });
});
