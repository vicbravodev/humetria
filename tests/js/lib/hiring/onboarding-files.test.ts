import { describe, expect, it } from 'vite-plus/test';
import {
    firstDayText,
    nextText,
    onboardingQuery,
    progressText,
    requirementQuery,
    rejectionText,
    viewerBody,
    uploadedText,
} from '@/lib/hiring/onboarding-files';

describe('nextText', () => {
    it('names what waits for review, joined as Spanish says it', () => {
        expect(
            nextText({
                kind: 'review',
                documents: ['Comprobante de domicilio', 'Cuenta para nómina'],
                more: 0,
            }),
        ).toBe('Por revisar: Comprobante de domicilio y Cuenta para nómina');
    });

    it('names up to three of what is owed and counts the rest', () => {
        expect(
            nextText({
                kind: 'missing',
                documents: ['INE', 'CURP', 'Constancia de situación fiscal'],
                more: 3,
            }),
        ).toBe('Faltan: INE, CURP, Constancia de situación fiscal y 3 más');
    });

    it('names one rejected document alone, and says when nothing is left', () => {
        expect(
            nextText({
                kind: 'rejected',
                documents: ['Acta de nacimiento'],
                more: 0,
            }),
        ).toBe('Rechazado: Acta de nacimiento');
        expect(nextText({ kind: 'none', documents: [], more: 0 })).toBe(
            'Documentos completos',
        );
    });
});

describe('progressText', () => {
    it('counts documents in singular and plural', () => {
        expect(progressText(6, 8)).toBe('6 de 8 documentos');
        expect(progressText(0, 1)).toBe('0 de 1 documento');
    });
});

describe('the queries of the lists', () => {
    it('leaves out what is empty', () => {
        expect(onboardingQuery({ q: '', tab: 'all' })).toEqual({});
        expect(onboardingQuery({ q: 'ana', tab: 'review' })).toEqual({
            q: 'ana',
            tab: 'review',
        });
        expect(requirementQuery({ q: '' })).toEqual({});
        expect(requirementQuery({ q: 'acta' })).toEqual({ q: 'acta' });
    });
});

describe('uploadedText', () => {
    it('tells the instant on the clock of Mexico City', () => {
        expect(uploadedText('2026-11-27T18:00:00+00:00')).toMatch(
            /27 nov.*12:00/,
        );
    });
});

describe('firstDayText', () => {
    const day = { startsOn: '2026-11-21', started: false, move: false };

    it('says when a new person starts, in the tense of the day, for RH and in usted for the person', () => {
        expect(firstDayText(day, 'rh')).toBe(
            'Ingresa el 21 de noviembre de 2026',
        );
        expect(firstDayText({ ...day, started: true }, 'rh')).toBe(
            'Ingresó el 21 de noviembre de 2026',
        );
        expect(firstDayText(day, 'person')).toBe(
            'Entra el 21 de noviembre de 2026',
        );
        expect(firstDayText({ ...day, started: true }, 'person')).toBe(
            'Entró el 21 de noviembre de 2026',
        );
    });

    it('calls a change of position by its name, whether or not it came', () => {
        expect(firstDayText({ ...day, move: true, started: true }, 'rh')).toBe(
            'Cambio de puesto, desde el 21 de noviembre de 2026',
        );
        expect(firstDayText({ ...day, move: true }, 'person')).toBe(
            'Cambia de puesto desde el 21 de noviembre de 2026',
        );
    });

    it('says nothing without a first day', () => {
        expect(firstDayText({ ...day, startsOn: null }, 'rh')).toBeNull();
    });
});

describe('viewerBody', () => {
    it('paints a photo wherever it is seen', () => {
        expect(viewerBody('image', true)).toBe('image');
        expect(viewerBody('image', false)).toBe('image');
    });

    it('frames a PDF only where the browser reads one inside a page', () => {
        expect(viewerBody('pdf', true)).toBe('frame');
        expect(viewerBody('pdf', false)).toBe('open-apart');
    });

    it('offers only the download of what a browser cannot show', () => {
        expect(viewerBody(null, true)).toBe('download-only');
    });
});

describe('rejectionText', () => {
    it('gives the reason, with the note when RH wrote one', () => {
        expect(rejectionText({ reason: 'No se lee', note: null })).toBe(
            'No se lee',
        );
        expect(
            rejectionText({ reason: 'No se lee', note: 'Está cortada' }),
        ).toBe('No se lee: Está cortada');
    });
});
