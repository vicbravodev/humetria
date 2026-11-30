import { describe, expect, it } from 'vite-plus/test';

import {
    answersLine,
    applicationState,
    entryLabel,
    openApplicationsLabel,
    personRole,
    sharedFact,
} from '@/lib/surveys/detail-text';

describe('the text of the detail of a survey', () => {
    it('names the state of an application, with its badge', () => {
        expect(applicationState('open')).toEqual({
            label: 'Abierta',
            variant: 'success',
        });
        expect(applicationState('scheduled')).toEqual({
            label: 'Programada',
            variant: 'secondary',
        });
        expect(applicationState('closed')).toEqual({
            label: 'Cerrada',
            variant: 'outline',
        });
        expect(applicationState('draft')).toEqual({
            label: 'Borrador',
            variant: 'secondary',
        });
    });

    it('names how people enter', () => {
        expect(entryLabel('open_link')).toBe('Enlace abierto');
        expect(entryLabel('roster')).toBe('Por plantilla');
    });

    it('counts the answers of an application by how people enter', () => {
        expect(
            answersLine({ status: 'open', answered: 23, invited: null }),
        ).toEqual({ value: '23', label: 'respuestas' });
        expect(
            answersLine({ status: 'open', answered: 1, invited: null }),
        ).toEqual({ value: '1', label: 'respuesta' });
        expect(
            answersLine({ status: 'closed', answered: 64, invited: 86 }),
        ).toEqual({ value: '64', label: 'de 86 contestaron' });
        expect(
            answersLine({ status: 'scheduled', answered: 0, invited: null }),
        ).toEqual({ value: '—', label: 'aún no abre' });
        expect(
            answersLine({ status: 'draft', answered: 0, invited: null }),
        ).toEqual({ value: '—', label: 'sin lanzar' });
    });

    it('says how many applications are open', () => {
        expect(openApplicationsLabel(0)).toBeNull();
        expect(openApplicationsLabel(1)).toBe('1 abierta');
        expect(openApplicationsLabel(3)).toBe('3 abiertas');
    });

    it('says who it is shared with', () => {
        expect(sharedFact(0)).toBe('Sin compartir');
        expect(sharedFact(1)).toBe('Compartida con 1 persona');
        expect(sharedFact(2)).toBe('Compartida con 2 personas');
    });

    it('says what each person may do with it', () => {
        expect(personRole({ creator: true, manages: true })).toBe(
            'La creó · puede gestionarla',
        );
        expect(personRole({ creator: false, manages: true })).toBe(
            'Puede gestionarla',
        );
        expect(personRole({ creator: false, manages: false })).toBe(
            'Puede verla',
        );
    });
});
