import { describe, expect, it } from 'vite-plus/test';

import { navSections } from '@/lib/nav-sections';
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

describe('navSections', () => {
    it('groups the panel by the three families the landing offers, after the company pages', () => {
        expect(
            shape(
                navSections({
                    tenant: acme(),
                    isStaff: false,
                    home: 'Acme',
                }),
            ),
        ).toEqual([
            ['Acme', ['Panel', 'Centros de trabajo', 'Empleados', 'Accesos']],
            [
                'Administración',
                ['Usuarios', 'Roles', 'Plan y uso', 'Privacidad'],
            ],
            [
                'Cumple la norma',
                ['NOM-035', 'NOM-037', 'Ley Silla', 'Asistencia'],
            ],
            ['Escucha a tu gente', ['Quejas', 'Clima', 'Pulso']],
            [
                'Ordena tu operación',
                [
                    'Vacaciones',
                    'Organigrama',
                    'Compensación',
                    'Reclutamiento',
                    'Ingresos',
                ],
            ],
        ]);
    });

    it('marks the company pages as the section without a heading', () => {
        expect(
            navSections({ tenant: acme(), isStaff: false }).map(
                (section) => section.key,
            ),
        ).toEqual(['main', 'admin', 'compliance', 'listening', 'operations']);
    });

    it('leaves out a family the role has nothing to open in', () => {
        expect(
            shape(
                navSections({
                    tenant: acme('viewer', false),
                    isStaff: false,
                }),
            ),
        ).toEqual([
            ['Humetría', ['Panel', 'Centros de trabajo', 'Accesos']],
            ['Cumple la norma', ['NOM-035', 'NOM-037', 'Ley Silla']],
        ]);
    });

    it('gives the committee its two standards, the outside handler its cases and a union Compensación', () => {
        expect(
            shape(
                navSections({
                    tenant: acme('committee', false),
                    isStaff: false,
                }),
            ),
        ).toEqual([['Cumple la norma', ['NOM-037', 'Ley Silla']]]);
        expect(
            navSections({
                tenant: outsideHandler,
                isStaff: false,
            }).map((section) => section.key),
        ).toEqual(['main']);
        expect(
            shape(
                navSections({
                    tenant: acme('owner', true, 'union'),
                    isStaff: false,
                }),
            ),
        ).toEqual([
            ['Humetría', ['Panel', 'Agremiados']],
            ['Administración', ['Usuarios', 'Roles', 'Plan y uso']],
            ['Ordena tu operación', ['Compensación']],
        ]);
    });

    it('adds the platform for the superadmin, and counts the evaluations in course on NOM-035', () => {
        const sections = navSections({
            tenant: acme(),
            isStaff: true,
            isSuperadmin: true,
            inCourse: 2,
        });

        expect(sections.map((section) => section.label).slice(-2)).toEqual([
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
            ['Ordena tu operación', ['Vacaciones']],
        ]);
    });

    it('shows the panel only with the work centers it is made of, as where a person lands', () => {
        expect(only({ view_dashboard: true })).toEqual([]);
        expect(only({ view_dashboard: true, view_work_centers: true })).toEqual(
            [['Acme', ['Panel', 'Centros de trabajo']]],
        );
        expect(only({ view_nom035_route: true, view_telework: true })).toEqual([
            ['Cumple la norma', ['NOM-035', 'NOM-037']],
        ]);
    });
});
