import { describe, expect, it } from 'vite-plus/test';

import {
    invoiceLookupText,
    normalizeFolio,
} from '@/lib/expenses/invoice-lookup';

describe('normalizeFolio', () => {
    it('reads a folio as the SAT writes it: without spaces, around it or inside, and in capitals', () => {
        expect(
            normalizeFolio('  5f8e2a1c-3b4d-4e6f- 9a7b-1c2d3e4f5a6b\t'),
        ).toBe('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B');
        expect(normalizeFolio('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')).toBe(
            '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B',
        );
        expect(normalizeFolio('   ')).toBe('');
    });
});

describe('invoiceLookupText', () => {
    it('says in whose request an invoice is, what it is, where it stands and which of its receipts', () => {
        expect(
            invoiceLookupText({
                found: 'request',
                requestId: '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c',
                name: 'Ana Solís',
                kindLabel: 'Reembolso',
                statusLabel: 'En revisión',
                line: 2,
            }),
        ).toEqual({
            before: 'Está en la solicitud de ',
            name: 'Ana Solís',
            after: '.',
            detail: 'Reembolso · En revisión · Partida 2',
        });
    });

    it('says in whose «Por enviar» an invoice is and since which day', () => {
        expect(
            invoiceLookupText({
                found: 'draft',
                name: 'Ana Solís',
                since: '2026-11-03',
            }),
        ).toEqual({
            before: 'Está en «Por enviar» de ',
            name: 'Ana Solís',
            after: ' desde el 3 de noviembre de 2026.',
            detail: null,
        });
    });

    it('keeps a day it cannot read as it came', () => {
        expect(
            invoiceLookupText({
                found: 'draft',
                name: 'Ana Solís',
                since: '2026-02-30',
            }).after,
        ).toBe(' desde el 2026-02-30.');
    });

    it('says nobody has an invoice nobody holds, and that it is free', () => {
        expect(invoiceLookupText({ found: 'none' })).toEqual({
            before: 'Nadie la tiene; queda libre.',
            name: null,
            after: '',
            detail: null,
        });
    });
});
