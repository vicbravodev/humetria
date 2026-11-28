import { describe, expect, it } from 'vite-plus/test';
import { withoutFilters } from '@/lib/clear-filters';

describe('withoutFilters', () => {
    it('takes the search and the page out of the address, and keeps the view', () => {
        expect(
            withoutFilters(
                '/admin/acme/attendance/people?status=late&q=ana&page=3',
                ['q'],
            ),
        ).toBe('/admin/acme/attendance/people?status=late');
    });

    it('takes out every filter it is given', () => {
        expect(
            withoutFilters(
                '/admin/acme/vacations/calendar?center=4&area=9&month=2026-11',
                ['center', 'area'],
            ),
        ).toBe('/admin/acme/vacations/calendar?month=2026-11');
    });

    it('leaves a bare address when nothing else was in it', () => {
        expect(withoutFilters('/admin/companies?q=zz', ['q'])).toBe(
            '/admin/companies',
        );
    });
});
