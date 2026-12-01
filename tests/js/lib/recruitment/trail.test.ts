import { describe, expect, it } from 'vite-plus/test';

import { onboardingTrail } from '@/lib/hiring/onboarding-trail';
import { recruitmentTrail } from '@/lib/recruitment/trail';

describe('the trails of hiring', () => {
    it('puts Reclutamiento under Talento', () => {
        expect(recruitmentTrail('Ajustes')).toEqual([
            { title: 'Talento' },
            { title: 'Reclutamiento' },
            { title: 'Ajustes' },
        ]);
    });

    it('puts Ingresos under Personas', () => {
        expect(
            onboardingTrail(
                { title: 'Ingresos', href: '/admin/acme/onboarding' },
                'Ajustes',
            ),
        ).toEqual([
            { title: 'Personas' },
            { title: 'Ingresos', href: '/admin/acme/onboarding' },
            { title: 'Ajustes' },
        ]);
    });
});
