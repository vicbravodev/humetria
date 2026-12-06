import { describe, expect, it } from 'vitest';
import {
    centerFacts,
    centerHow,
    centerPeopleText,
    centerScreensText,
    centerState,
    centerZonesText,
    fieldCentersLine,
} from '@/lib/attendance/center-state';

describe('centerState', () => {
    it('is not ready without a zone, whatever its screens: nobody marks with their location', () => {
        expect(centerState({ zones: 0, screens: 2 }, true)).toMatchObject({
            ready: false,
            label: 'Sin zonas',
            variant: 'destructive',
            action: 'Agregar la primera zona',
        });
    });

    it('asks for a screen when the policy asks for the QR on site and none shows the code', () => {
        expect(centerState({ zones: 1, screens: 0 }, true)).toMatchObject({
            ready: false,
            label: 'Falta pantalla QR',
            variant: 'warning',
            action: 'Activar pantalla QR',
            problem:
                'Tu política pide QR en el centro y la pantalla aún no está activa: hoy nadie puede marcar en sitio.',
        });
    });

    it('does not ask for a screen when the policy does not need the QR', () => {
        expect(centerState({ zones: 1, screens: 0 }, false)).toMatchObject({
            ready: true,
            label: 'Listo para marcar',
            variant: 'success',
            problem: null,
            action: null,
        });
    });

    it('is ready in the field with neither a zone nor a screen: its people mark from their phone', () => {
        expect(
            centerState({ zones: 0, screens: 0, mode: 'field' }, true),
        ).toEqual({
            ready: true,
            label: 'En campo',
            variant: 'success',
            problem: null,
            action: null,
        });
    });

    it('is ready with a zone and a screen', () => {
        expect(
            centerState({ zones: 1, screens: 1, mode: 'company' }, true).label,
        ).toBe('Listo para marcar');
        expect(centerState({ zones: 3, screens: 1 }, true).ready).toBe(true);
    });
});

describe('centerFacts', () => {
    it('counts its people, zones and active screens', () => {
        expect(centerFacts({ people: 5, zones: 2, screens: 0 })).toBe(
            '5 personas · 2 zonas · 0 pantallas activas',
        );
        expect(centerFacts({ people: 1, zones: 1, screens: 1 })).toBe(
            '1 persona · 1 zona · 1 pantalla activa',
        );
    });
});

describe('fieldCentersLine', () => {
    it('says how many centers mark in the field instead of by the policy, in the singular when it is one', () => {
        expect(fieldCentersLine(0)).toBe(
            'Todos tus centros marcan igual que la empresa.',
        );
        expect(fieldCentersLine(1)).toBe(
            '1 centro marca en campo: ahí no se piden zonas ni QR, y lo demás de esta política le aplica salvo lo que el centro cambie.',
        );
        expect(fieldCentersLine(3)).toBe(
            '3 centros marcan en campo: ahí no se piden zonas ni QR, y lo demás de esta política les aplica salvo lo que cada centro cambie.',
        );
    });
});

describe('centerHow', () => {
    it('says how its people mark: like the company, with the QR when the policy asks for it, or in the field', () => {
        expect(centerHow({ mode: 'company' }, true)).toEqual({
            label: 'Como la empresa',
            note: 'QR y ubicación',
        });
        expect(centerHow({ mode: 'company' }, false)).toEqual({
            label: 'Como la empresa',
            note: 'Solo ubicación',
        });
        expect(centerHow({ mode: 'field' }, true)).toEqual({
            label: 'En campo',
            note: 'Ubicación sin zona, QR opcional',
        });
    });

    it('says a center marks by rules of its own, how many, and what they ask (criterio 4.1)', () => {
        expect(centerHow({ mode: 'company', ownRules: 1 }, false)).toEqual({
            label: 'Reglas propias',
            note: 'Solo ubicación · 1 propia',
        });
        expect(centerHow({ mode: 'company', ownRules: 3 }, true)).toEqual({
            label: 'Reglas propias',
            note: 'QR y ubicación · 3 propias',
        });
        expect(centerHow({ mode: 'company', ownRules: 0 }, true).label).toBe(
            'Como la empresa',
        );
    });
});

describe('centerZonesText', () => {
    it('counts its zones, says when it has none, and that a center in the field needs none', () => {
        expect(centerZonesText({ zones: 2, mode: 'company' })).toBe('2 zonas');
        expect(centerZonesText({ zones: 1, mode: 'company' })).toBe('1 zona');
        expect(centerZonesText({ zones: 0, mode: 'company' })).toBe(
            'Sin zonas',
        );
        expect(centerZonesText({ zones: 0, mode: 'field' })).toBe(
            'No necesita',
        );
        expect(centerZonesText({ zones: 1, mode: 'field' })).toBe('1 zona');
    });
});

describe('centerScreensText', () => {
    it('counts the screens that show the code, and says none is needed in the field or without the QR', () => {
        expect(centerScreensText({ screens: 2, mode: 'company' }, true)).toBe(
            '2 activas',
        );
        expect(centerScreensText({ screens: 1, mode: 'company' }, true)).toBe(
            '1 activa',
        );
        expect(centerScreensText({ screens: 0, mode: 'company' }, true)).toBe(
            'Sin pantallas',
        );
        expect(centerScreensText({ screens: 0, mode: 'company' }, false)).toBe(
            'No necesita',
        );
        expect(centerScreensText({ screens: 0, mode: 'field' }, true)).toBe(
            'No necesita',
        );
        expect(centerScreensText({ screens: 1, mode: 'field' }, true)).toBe(
            '1 activa',
        );
    });
});

describe('centerPeopleText', () => {
    it('counts the people of a center, in the singular when it is one', () => {
        expect(centerPeopleText(1)).toBe('1 persona');
        expect(centerPeopleText(0)).toBe('0 personas');
        expect(centerPeopleText(63)).toBe('63 personas');
    });
});
