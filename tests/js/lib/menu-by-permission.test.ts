import { describe, expect, it } from 'vite-plus/test';

import { mainNavItems } from '@/lib/app-navigation';
import { listeningNavItems, timeNavItems } from '@/lib/area-navigation';
import { mobileTabs } from '@/lib/mobile-tabs';
import { navSections } from '@/lib/nav-sections';
import { templateCan } from '../support/tenant-can';
import type { CompanyRoleKey } from '@/types';

const acme = (
    role: CompanyRoleKey,
    template: string,
    extra: string[] = [],
) => ({
    slug: 'acme',
    role,
    can: templateCan(template, extra),
});

const titles = (items: { title: string }[]) => items.map((item) => item.title);

/** Every place the menu is drawn: the sidebar's groups (only those it shows) and the phone's tabs. */
const menu = (tenant: ReturnType<typeof acme>) => ({
    ...Object.fromEntries(
        navSections({ tenant, isStaff: false }).map((section) => [
            section.key,
            titles(section.items),
        ]),
    ),
    tabs: mobileTabs(tenant, false).map((tab) => tab.title),
});

describe('the menu of each template', () => {
    it('stays what it was for the templates, by area of HR', () => {
        const company = {
            main: ['Panel'],
            people: ['Empleados', 'Organigrama', 'Ingresos', 'Accesos'],
            talent: ['Reclutamiento'],
            time: ['Asistencia', 'Vacaciones'],
            pay: ['Compensación', 'Gastos'],
            compliance: ['NOM-035', 'NOM-037', 'Ley Silla'],
            listening: ['Clima', 'Pulso', 'Encuestas', 'Quejas'],
        };

        expect(menu(acme('owner', 'owner'))).toEqual({
            ...company,
            company: ['Centros de trabajo', 'Configuración'],
            tabs: ['Panel', 'Normas', 'Operación', 'Quejas', 'Más'],
        });
        expect(menu(acme('hr', 'hr'))).toEqual({
            ...company,
            company: ['Centros de trabajo'],
            tabs: ['Panel', 'Normas', 'Operación', 'Quejas', 'Más'],
        });
        expect(menu(acme('viewer', 'viewer'))).toEqual({
            main: ['Panel'],
            people: ['Organigrama', 'Ingresos', 'Accesos'],
            talent: ['Reclutamiento'],
            time: ['Asistencia', 'Vacaciones'],
            pay: ['Gastos'],
            compliance: ['NOM-035', 'NOM-037', 'Ley Silla'],
            listening: ['Clima', 'Pulso', 'Encuestas'],
            company: ['Centros de trabajo'],
            tabs: ['Panel', 'Normas', 'Operación', 'Más'],
        });
    });

    it('keeps the narrow templates to their own tools', () => {
        expect(menu(acme('committee', 'committee'))).toEqual({
            compliance: ['NOM-037', 'Ley Silla'],
            listening: ['Quejas'],
            tabs: ['Normas', 'Quejas', 'Más'],
        });
        expect(menu(acme('complaints', 'complaints'))).toEqual({
            main: ['Casos', 'Cómo se atiende'],
            tabs: ['Quejas', 'Más'],
        });
        expect(menu(acme('accounting', 'accounting'))).toEqual({
            pay: ['Gastos'],
            tabs: ['Operación', 'Más'],
        });
        expect(menu(acme('recruiter', 'recruiter'))).toEqual({
            people: ['Ingresos'],
            talent: ['Reclutamiento'],
            tabs: ['Más'],
        });
    });
});

describe('the menu of a template given more permissions', () => {
    it('shows the handler of complaints given attendance its attendance besides its cases', () => {
        const tenant = acme('complaints', 'complaints', ['view_attendance']);

        expect(titles(timeNavItems(tenant))).toEqual(['Asistencia']);
        expect(titles(listeningNavItems(tenant))).toEqual(['Quejas']);
    });

    it('shows the Comisión given the centers and the access of workers their pages, and the panel the centers complete', () => {
        const tenant = acme('committee', 'committee', [
            'view_work_centers',
            'view_worker_access',
        ]);

        expect(menu(tenant)).toMatchObject({
            main: ['Panel'],
            people: ['Accesos'],
            company: ['Centros de trabajo'],
        });
        expect(titles(mainNavItems(tenant, false))).toEqual(['Panel']);
    });

    it('gives a role of the company that only handles complaints the menu of the outside handler', () => {
        expect(menu(acme('custom_9f2', 'complaints'))).toEqual(
            menu(acme('complaints', 'complaints')),
        );
    });

    it('gives a role of the company made like the Comisión the menu of the Comisión', () => {
        expect(menu(acme('custom_9f2', 'committee'))).toEqual(
            menu(acme('committee', 'committee')),
        );
    });
});
