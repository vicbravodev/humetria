import { describe, expect, it } from 'vite-plus/test';
import {
    nextText,
    onboardingQuery,
    progressText,
    requirementQuery,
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
