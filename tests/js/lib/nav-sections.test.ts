import { describe, expect, it } from 'vite-plus/test';

import { navSections } from '@/lib/nav-sections';
import { toUrl } from '@/lib/utils';
import { can, templateCan } from '../support/tenant-can';

type Role = 'owner' | 'hr' | 'viewer' | 'committee' | 'complaints';

const acme = (role: Role = 'owner', allowed = true, type?: 'union') => ({
    slug: 'acme',
    role,
    // The Comisión and the outside handler carry what the server gives their templates (without the cases when not allowed).
    can:
        role === 'committee' || role === 'complaints'
            ? {
                  ...templateCan(role),
                  ...(allowed ? {} : { handle_complaints: false }),
              }
            : can(allowed, allowed),
    ...(type === undefined ? {} : { type }),
});

// The outside handler of complaints may only handle them: the server shares nothing else with it.
const outsideHandler = {
    ...acme('complaints', false),
    can: templateCan('complaints'),
};

const shape = (sections: ReturnType<typeof navSections>) =>
    sections.map((section) => [
        section.label,
        section.items.map((item) => item.title),
    ]);

// The whole panel of an owner: Panel and Pendientes, then the pages by area of HR, the company's own last.
const OWNER_PANEL = [
    ['Acme', ['Panel', 'Pendientes']],
    ['Personas', ['Empleados', 'Organigrama', 'Ingresos', 'Accesos']],
    ['Talento', ['Reclutamiento']],
    ['Tiempo', ['Asistencia', 'Vacaciones']],
    ['Pagos', ['Compensación', 'Gastos']],
    ['Cumplimiento', ['NOM-035', 'NOM-037', 'Ley Silla']],
    ['Escucha', ['Clima', 'Pulso', 'Encuestas', 'Quejas']],
    ['Empresa', ['Centros de trabajo', 'Configuración']],
];

describe('navSections', () => {
    it('groups the panel by area of HR, after Panel and Pendientes', () => {
        expect(
            shape(
                navSections({
                    tenant: acme(),
                    isStaff: false,
                    pending: 4,
                    home: 'Acme',
                }),
            ),
        ).toEqual(OWNER_PANEL);
    });

    it('keys the groups in the order of the menu, the daily pages without a heading', () => {
        expect(
            navSections({ tenant: acme(), isStaff: false, pending: 0 }).map(
                (section) => section.key,
            ),
        ).toEqual([
            'main',
            'people',
            'talent',
            'time',
            'pay',
            'compliance',
            'listening',
            'company',
        ]);
    });

    it('counts what is pending on Pendientes, and leaves it out when no source applies to the person', () => {
        const main = (pending: number | null) =>
            navSections({ tenant: acme(), isStaff: false, pending })[0];

        expect(main(4)?.items[1]).toMatchObject({
            title: 'Pendientes',
            badge: 4,
        });
        expect(toUrl(main(4)?.items[1]?.href ?? '')).toBe(
            '/admin/acme/pending',
        );
        expect(main(null)?.items.map((item) => item.title)).toEqual(['Panel']);
    });
});

describe('navSections for each kind of role', () => {
    it('leaves out a group the role has nothing to open in', () => {
        expect(
            shape(
                navSections({
                    tenant: acme('viewer', false),
                    isStaff: false,
                }),
            ),
        ).toEqual([
            ['Humetría', ['Panel']],
            ['Personas', ['Accesos']],
            ['Cumplimiento', ['NOM-035', 'NOM-037', 'Ley Silla']],
            ['Empresa', ['Centros de trabajo']],
        ]);
    });

    it('gives the committee its two standards and the outside handler only its cases, even with something pending', () => {
        expect(
            shape(
                navSections({
                    tenant: acme('committee', false),
                    isStaff: false,
                }),
            ),
        ).toEqual([['Cumplimiento', ['NOM-037', 'Ley Silla']]]);
        expect(
            shape(
                navSections({
                    tenant: outsideHandler,
                    isStaff: false,
                    pending: 3,
                }),
            ),
        ).toEqual([['Humetría', ['Casos', 'Cómo se atiende']]]);
    });

    it('gives a union its members under Personas and Compensación under Pagos, with no compliance and no Pendientes', () => {
        expect(
            shape(
                navSections({
                    tenant: acme('owner', true, 'union'),
                    isStaff: false,
                    pending: 2,
                }),
            ),
        ).toEqual([
            ['Humetría', ['Panel']],
            ['Personas', ['Agremiados']],
            ['Pagos', ['Compensación']],
            ['Empresa', ['Configuración']],
        ]);
    });

    it('adds the console, the sales desk and the platform for the superadmin, and counts the evaluations in course on NOM-035', () => {
        const sections = navSections({
            tenant: acme(),
            isStaff: true,
            isSuperadmin: true,
            inCourse: 2,
        });

        expect(sections.map((section) => section.label).slice(-3)).toEqual([
            'Consola',
            'Ventas',
            'Plataforma',
        ]);
        expect(
            sections.find((section) => section.key === 'compliance')?.items[0]
                ?.badge,
        ).toBe(2);
    });
});

describe("navSections for a role of the company's own", () => {
    // A role of the company's own with only these permissions on.
    const only = (allowed: Record<string, boolean>) =>
        shape(
            navSections({
                tenant: {
                    slug: 'acme',
                    role: 'custom_5b0c',
                    can: {
                        ...can(false, false),
                        ...Object.fromEntries(
                            Object.keys(can(false, false)).map((key) => [
                                key,
                                false,
                            ]),
                        ),
                        ...allowed,
                    },
                },
                isStaff: false,
                home: 'Acme',
            }),
        );

    it("shows a role of the company's own only the pages its permissions open, so no link answers 403", () => {
        expect(only({ view_vacations: true })).toEqual([
            ['Tiempo', ['Vacaciones']],
        ]);
    });

    it('shows the panel only with the work centers it is made of, as where a person lands', () => {
        expect(only({ view_dashboard: true })).toEqual([]);
        expect(only({ view_dashboard: true, view_work_centers: true })).toEqual(
            [
                ['Acme', ['Panel']],
                ['Empresa', ['Centros de trabajo']],
            ],
        );
        expect(only({ view_nom035_route: true, view_telework: true })).toEqual([
            ['Cumplimiento', ['NOM-035', 'NOM-037']],
        ]);
    });
});
