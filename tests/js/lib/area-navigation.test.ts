import { describe, expect, it } from 'vite-plus/test';

import { complianceNavItems } from '@/lib/app-navigation';
import {
    companyNavItems,
    listeningNavItems,
    payNavItems,
    peopleNavItems,
    timeNavItems,
} from '@/lib/area-navigation';
import { toUrl } from '@/lib/utils';
import type { NavItem, NavTenant } from '@/types';
import { can, templateCan } from '../support/tenant-can';

const acme = (
    allowed = true,
    role: 'owner' | 'hr' | 'viewer' | 'committee' | 'complaints' = 'owner',
) => ({
    slug: 'acme',
    role,
    // The Comisión and the outside handler carry what the server gives their templates, nothing more.
    can:
        role === 'committee' || role === 'complaints'
            ? templateCan(role)
            : can(allowed, allowed),
});

const links = (items: NavItem[]) =>
    items.map((item) => [item.title, toUrl(item.href)]);
const titles = (items: NavItem[]) => items.map((item) => item.title);
const union: NavTenant = { ...acme(), type: 'union' };

describe('listeningNavItems', () => {
    it('offers Clima, Pulso, Encuestas and Quejas, last, to whoever may open them in a company', () => {
        expect(links(listeningNavItems(acme()))).toEqual([
            ['Clima', '/admin/acme/climate'],
            ['Pulso', '/admin/acme/pulse'],
            ['Encuestas', '/admin/acme/surveys'],
            ['Quejas', '/admin/acme/complaints'],
        ]);
    });

    it('offers each to whoever may only view it, and none to a union', () => {
        const tenant = acme(false, 'viewer');

        for (const [permission, title] of [
            ['view_surveys', 'Encuestas'],
            ['view_climate', 'Clima'],
            ['view_pulse', 'Pulso'],
        ]) {
            const only = {
                ...tenant,
                can: { ...tenant.can, [permission ?? '']: true },
            };

            expect(titles(listeningNavItems(only))).toEqual([title]);
            expect(listeningNavItems({ ...only, type: 'union' })).toEqual([]);
        }
        expect(listeningNavItems(tenant)).toEqual([]);
    });

    it('keeps Quejas out for a union and for the outside handler, whose cases are its whole menu', () => {
        expect(listeningNavItems(union)).toEqual([]);
        expect(
            titles(listeningNavItems(acme(true, 'complaints'))),
        ).not.toContain('Quejas');
    });
});

describe('peopleNavItems', () => {
    it('offers Empleados, the org chart, Reclutamiento, Ingresos and Accesos, in that order', () => {
        expect(links(peopleNavItems(acme()))).toEqual([
            ['Empleados', '/admin/acme/employees'],
            ['Organigrama', '/admin/acme/org-chart'],
            ['Reclutamiento', '/admin/acme/recruitment/vacancies'],
            ['Ingresos', '/admin/acme/onboarding'],
            ['Accesos', '/admin/acme/access'],
        ]);
    });

    it('lists the pages of the org chart under it', () => {
        expect(
            links(
                peopleNavItems(acme()).find(
                    (item) => item.title === 'Organigrama',
                )?.children ?? [],
            ),
        ).toEqual([
            ['Organigrama', '/admin/acme/org-chart'],
            ['Lista', '/admin/acme/org-chart/quality'],
        ]);
    });

    it('lists the files of the new people, then their Ajustes', () => {
        expect(
            links(
                peopleNavItems(acme()).find((item) => item.title === 'Ingresos')
                    ?.children ?? [],
            ),
        ).toEqual([
            ['Expedientes', '/admin/acme/onboarding'],
            ['Ajustes', '/admin/acme/settings/tools/onboarding'],
        ]);
    });

    it('calls a union’s people its members, with no org chart, files or access', () => {
        expect(links(peopleNavItems(union))).toEqual([
            ['Agremiados', '/admin/acme/employees'],
        ]);
    });

    it('offers the org chart alone to whoever may only view it, beside the access every role sees', () => {
        const tenant = acme(false, 'viewer');

        expect(
            titles(
                peopleNavItems({
                    ...tenant,
                    can: { ...tenant.can, view_org_chart: true },
                }),
            ),
        ).toEqual(['Organigrama', 'Accesos']);
    });
});

describe('Reclutamiento under Personas', () => {
    it('lists the pages of Reclutamiento, Métricas after the offers, then its Ajustes', () => {
        const pages = (tenant: ReturnType<typeof acme>) =>
            peopleNavItems(tenant).find(
                (item) => item.title === 'Reclutamiento',
            )?.children ?? [];

        expect(links(pages(acme()))).toEqual([
            ['Vacantes', '/admin/acme/recruitment/vacancies'],
            ['Requisiciones', '/admin/acme/recruitment/requisitions'],
            ['Ofertas', '/admin/acme/recruitment/offers'],
            ['Métricas', '/admin/acme/recruitment/metrics'],
            ['Ajustes', '/admin/acme/settings/tools/recruitment'],
        ]);
        expect(pages(union)).toEqual([]);
    });
});

describe('timeNavItems and payNavItems', () => {
    it('offer Asistencia and Vacaciones, then Compensación and Gastos', () => {
        expect(titles(timeNavItems(acme()))).toEqual([
            'Asistencia',
            'Vacaciones',
        ]);
        expect(titles(payNavItems(acme()))).toEqual(['Compensación', 'Gastos']);
    });

    it('offer a union Compensación alone: its roster has no attendance, vacations nor expenses here', () => {
        expect(timeNavItems(union)).toEqual([]);
        expect(links(payNavItems(union))).toEqual([
            ['Compensación', '/admin/acme/compensation'],
        ]);
    });

    it('keep Vacaciones and Gastos out for the outside handler of complaints', () => {
        expect(timeNavItems(acme(true, 'complaints'))).toEqual([]);
        expect(payNavItems(acme(true, 'complaints'))).toEqual([]);
    });
});

describe('companyNavItems', () => {
    it('offers the work centers and Configuración, the door to the settings', () => {
        expect(links(companyNavItems(acme()))).toEqual([
            ['Centros de trabajo', '/admin/acme/work-centers'],
            ['Configuración', '/admin/acme/members'],
        ]);
        expect(
            titles(companyNavItems({ ...acme(), can: can(true, false) })),
        ).toEqual(['Centros de trabajo']);
        expect(titles(companyNavItems(union))).toEqual(['Configuración']);
    });
});

describe('the groups outside a company or without permission', () => {
    it('offer nothing to a role that cannot view them, nor outside a company', () => {
        for (const items of [
            listeningNavItems,
            timeNavItems,
            payNavItems,
        ]) {
            expect(items(acme(false, 'viewer'))).toEqual([]);
            expect(items(null)).toEqual([]);
        }
        expect(peopleNavItems(null)).toEqual([]);
        expect(companyNavItems(null)).toEqual([]);
    });

    it('keep the standards alone under Cumplimiento, none for a union', () => {
        expect(complianceNavItems(union)).toEqual([]);
        expect(titles(complianceNavItems(acme()))).toEqual([
            'NOM-035',
            'NOM-037',
            'Ley Silla',
        ]);
    });
});
