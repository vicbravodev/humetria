import { describe, expect, it } from 'vite-plus/test';

import { formatEmployerRegistration } from '@/lib/employer-registration';

describe('formatEmployerRegistration', () => {
    it('writes a registration as the IMSS card prints it', () => {
        expect(formatEmployerRegistration('Y5412345101')).toBe(
            'Y54-12345-10-1',
        );
    });

    it('says when there is none', () => {
        expect(formatEmployerRegistration(null)).toBe('Sin registro patronal');
    });
});
