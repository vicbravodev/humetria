import { describe, expect, it } from 'vite-plus/test';

import { demosLine, quietLine, whatsAppLine } from '@/lib/overview';

describe('demosLine', () => {
    it('says how many wait, in the right number', () => {
        expect(demosLine(0)).toBe('Ninguna espera respuesta.');
        expect(demosLine(1)).toBe('1 espera respuesta.');
        expect(demosLine(3)).toBe('3 esperan respuesta.');
    });
});

describe('quietLine', () => {
    it('says how many companies have not entered, in the right number', () => {
        expect(quietLine(0)).toContain('Todas');
        expect(quietLine(1)).toContain('1 empresa no tiene');
        expect(quietLine(4)).toContain('4 empresas no tienen');
    });
});

describe('whatsAppLine', () => {
    it('says what Meta charged, what was charged to the companies and the margin', () => {
        const line = whatsAppLine({
            messages: 4,
            costCents: 68,
            chargedCents: 88,
            marginCents: 20,
        });

        expect(line).toBe(
            'Costo de Meta $0.68\u00A0MXN · cobrado $0.88\u00A0MXN · margen $0.20\u00A0MXN.',
        );
    });

    it('says nothing went out when there are no messages', () => {
        expect(
            whatsAppLine({
                messages: 0,
                costCents: 0,
                chargedCents: 0,
                marginCents: 0,
            }),
        ).toBe('Todavía no sale ningún mensaje este mes.');
    });
});
