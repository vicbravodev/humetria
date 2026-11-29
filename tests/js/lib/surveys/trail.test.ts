import { describe, expect, it } from 'vite-plus/test';

import { surveysTrail } from '@/lib/surveys/trail';

describe('the breadcrumbs of Encuestas', () => {
    it('links the tool only from a page under it', () => {
        expect(surveysTrail('/admin/acme/surveys')).toEqual([
            { title: 'Escucha a tu gente' },
            { title: 'Encuestas' },
        ]);
        expect(
            surveysTrail('/admin/acme/surveys', { title: 'Comedor' }),
        ).toEqual([
            { title: 'Escucha a tu gente' },
            { title: 'Encuestas', href: '/admin/acme/surveys' },
            { title: 'Comedor' },
        ]);
    });
});
