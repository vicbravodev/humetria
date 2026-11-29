import { describe, expect, it } from 'vite-plus/test';

import { satLabel, satTone, satWarns } from '@/lib/expenses/sat';

describe('satLabel', () => {
    it('says what the SAT answered in a few words', () => {
        expect(satLabel('pending')).toBe('Consultando al SAT');
        expect(satLabel('valid')).toBe('Vigente en el SAT');
        expect(satLabel('cancelled')).toBe('Cancelada en el SAT');
        expect(satLabel('not_found')).toBe('No está en el SAT');
        expect(satLabel('unavailable')).toBe('El SAT no respondió');
    });
});

describe('satWarns', () => {
    it('warns only of a cancelled invoice or one the SAT does not know', () => {
        expect(satWarns('cancelled')).toBe(true);
        expect(satWarns('not_found')).toBe(true);
        expect(satWarns('valid')).toBe(false);
        expect(satWarns('pending')).toBe(false);
        expect(satWarns('unavailable')).toBe(false);
    });
});

describe('satTone', () => {
    it('paints a valid invoice as done, a cancelled or unknown one as a warning, and the rest as waiting', () => {
        expect(satTone('valid')).toBe('success');
        expect(satTone('cancelled')).toBe('destructive');
        expect(satTone('not_found')).toBe('destructive');
        expect(satTone('pending')).toBe('secondary');
        expect(satTone('unavailable')).toBe('secondary');
    });
});
