import { describe, expect, it } from 'vite-plus/test';

import { complianceNavItems, mainNavItems } from '@/lib/app-navigation';
import { listeningNavItems } from '@/lib/area-navigation';
import { navSections } from '@/lib/nav-sections';
import { can, templateCan } from '../support/tenant-can';

const acme = (role: 'owner' | 'complaints' = 'owner') => ({
    slug: 'acme',
    role,
    // The outside handler carries what the server gives its template, nothing more.
    can: role === 'complaints' ? templateCan(role) : can(true, true),
});

describe('the menu of a company with only some modules', () => {
    const owner = acme();
    const withModules = (modules: string[]) => ({ ...owner, modules });
    const compliance = (modules: string[]) =>
        complianceNavItems(withModules(modules)).map((item) => item.title);
    const listening = (modules: string[]) =>
        listeningNavItems(withModules(modules)).map((item) => item.title);
    // The tools of Personas, Tiempo and Pagos, in the order of the menu.
    const operations = (modules: string[]) =>
        navSections({ tenant: withModules(modules), isStaff: false })
            .filter(
                ({ key }) =>
                    key === 'people' || key === 'time' || key === 'pay',
            )
            .flatMap((section) => section.items)
            .map((item) => item.title)
            .filter((title) => title !== 'Empleados' && title !== 'Accesos');

    it('lists only the compliance tools whose module the company has', () => {
        expect(
            compliance(['attendance', 'nom035', 'nom037', 'seating']),
        ).toEqual(['NOM-035', 'NOM-037', 'Ley Silla']);
        expect(compliance(['nom035', 'seating'])).toEqual([
            'NOM-035',
            'Ley Silla',
        ]);
        expect(compliance(['attendance'])).toEqual([]);
        expect(compliance(['pulse'])).toEqual([]);
    });

    it('lists only the tools that listen whose module the company has', () => {
        expect(listening(['complaints', 'climate', 'pulse'])).toEqual([
            'Clima',
            'Pulso',
            'Quejas',
        ]);
        expect(listening(['climate'])).toEqual(['Clima']);
        expect(listening(['pulse'])).toEqual(['Pulso']);
        expect(listening(['complaints'])).toEqual(['Quejas']);
        expect(listening(['custom_surveys'])).toEqual(['Encuestas']);
        expect(listening(['attendance'])).toEqual([]);
    });

    it('lists only the tools that order the operation whose module the company has, Compensación included: it is a module like the rest', () => {
        expect(operations(['vacations', 'org_chart', 'compensation'])).toEqual([
            'Organigrama',
            'Vacaciones',
            'Compensación',
        ]);
        expect(operations(['vacations', 'org_chart'])).toEqual([
            'Organigrama',
            'Vacaciones',
        ]);
        expect(operations(['vacations'])).toEqual(['Vacaciones']);
        expect(operations(['org_chart'])).toEqual(['Organigrama']);
        expect(operations(['compensation'])).toEqual(['Compensación']);
        expect(operations(['attendance'])).toEqual(['Asistencia']);
        expect(operations(['nom035'])).toEqual([]);
    });

    it('lists everything when the page has no module list yet', () => {
        expect(complianceNavItems(owner).map((item) => item.title)).toEqual([
            'NOM-035',
            'NOM-037',
            'Ley Silla',
        ]);
        expect(listeningNavItems(owner).map((item) => item.title)).toEqual([
            'Clima',
            'Pulso',
            'Encuestas',
            'Quejas',
        ]);
        expect(
            navSections({ tenant: owner, isStaff: false })
                .filter(({ key }) =>
                    ['people', 'time', 'pay'].includes(key ?? ''),
                )
                .flatMap((section) => section.items)
                .map((item) => item.title),
        ).toEqual([
            'Empleados',
            'Organigrama',
            'Reclutamiento',
            'Ingresos',
            'Accesos',
            'Asistencia',
            'Vacaciones',
            'Compensación',
            'Gastos',
        ]);
    });

    it('leaves the outside handler of complaints with no menu when the company has no complaints module', () => {
        const handler = { ...acme('complaints') };

        expect(
            mainNavItems({ ...handler, modules: ['complaints'] }, false),
        ).not.toEqual([]);
        expect(
            mainNavItems({ ...handler, modules: ['nom035'] }, false),
        ).toEqual([]);
    });
});
