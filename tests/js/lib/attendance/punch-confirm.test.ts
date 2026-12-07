import { describe, expect, it } from 'vitest';
import { confirmText } from '@/lib/attendance/punch-confirm';

describe('confirmText', () => {
    it('asks the end before the day is complete: «¿Terminar su jornada?», with how much is done for the person of the session', () => {
        expect(
            confirmText('end', { workedMinutes: 190, scheduledMinutes: 480 }),
        ).toEqual({
            title: '¿Terminar su jornada?',
            text: 'Lleva 3 h 10 min de 8 h.',
        });
        expect(
            confirmText('end', { workedMinutes: 45, scheduledMinutes: null }),
        ).toEqual({ title: '¿Terminar su jornada?', text: 'Lleva 45 min.' });
    });

    it('tells a phone that only knows the name no hours', () => {
        expect(confirmText('end', null).text).toBe(
            'Todavía no completa su jornada.',
        );
        expect(confirmText('break_start', {}).text).toBe(
            'Todavía no completa su jornada.',
        );
    });

    it('asks another break as a break', () => {
        expect(confirmText('break_start', null).title).toBe(
            '¿Tomar otra pausa?',
        );
    });
});
