import { describe, expect, it } from 'vitest';
import { acknowledgementText } from '@/lib/hiring/contract-acknowledgement';

describe('acknowledgementText', () => {
    it('says where the acknowledgement of the contract stands, for RH', () => {
        expect(acknowledgementText({ state: 'pending', on: null })).toBe(
            'Acuse pendiente en su portal',
        );
        expect(acknowledgementText({ state: 'signed', on: '2026-11-27' })).toBe(
            'Acuse firmado el 27 de noviembre de 2026',
        );
        expect(
            acknowledgementText({ state: 'outdated', on: '2026-11-27' }),
        ).toBe(
            'El contrato cambió tras su acuse: lo firma de nuevo en su portal',
        );
    });
});
