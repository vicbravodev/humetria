import { describe, expect, it } from 'vite-plus/test';

import {
    careersQuery,
    openingsText,
    vacanciesCount,
} from '@/lib/recruitment/careers-board';

describe('careersQuery', () => {
    it('leaves out what is empty', () => {
        expect(careersQuery({ q: '', center: '', area: '', mode: '' })).toEqual(
            {},
        );
        expect(
            careersQuery({
                q: 'técnico',
                center: 'c1',
                area: '',
                mode: 'remote',
            }),
        ).toEqual({ q: 'técnico', center: 'c1', mode: 'remote' });
    });
});

describe('counts', () => {
    it('says one or many', () => {
        expect(vacanciesCount(1)).toBe('1 vacante');
        expect(vacanciesCount(0)).toBe('0 vacantes');
        expect(vacanciesCount(3)).toBe('3 vacantes');
        expect(openingsText(0)).toBeNull();
        expect(openingsText(1)).toBe('1 plaza');
        expect(openingsText(3)).toBe('3 plazas');
    });
});
