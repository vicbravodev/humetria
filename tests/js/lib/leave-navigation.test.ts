import { describe, expect, it } from 'vite-plus/test';

import { activeChild } from '@/lib/app-navigation';
import { timeNavItems } from '@/lib/area-navigation';
import { toUrl } from '@/lib/utils';
import { can } from '../support/tenant-can';

const acme = (manage: boolean, view = true) => ({
    slug: 'acme',
    role: manage ? ('hr' as const) : ('viewer' as const),
    can: {
        ...can(manage, manage),
        view_vacations: view,
        manage_vacations: manage,
    },
});

const vacations = (manage: boolean, view = true) =>
    timeNavItems(acme(manage, view)).find(
        (item) => item.title === 'Vacaciones',
    );

describe('the vacations in the sidebar', () => {
    it('opens under Tiempo with their five pages, for whoever may view them', () => {
        const tenant = acme(false);
        const items = timeNavItems(tenant);
        const entry = items.find((item) => item.title === 'Vacaciones');

        expect(items.map((item) => item.title)).toEqual(['Vacaciones']);
        expect(toUrl(entry?.href ?? '')).toBe('/admin/acme/vacations');
        expect(
            (entry?.children ?? []).map((item) => [
                item.title,
                toUrl(item.href),
            ]),
        ).toEqual([
            ['Resumen', '/admin/acme/vacations'],
            ['Solicitudes', '/admin/acme/vacations/requests'],
            ['Calendario', '/admin/acme/vacations/calendar'],
            ['Saldos', '/admin/acme/vacations/balances'],
            ['Ajustes', '/admin/acme/settings/tools/vacations'],
        ]);
    });

    it('gathers the policies, the settings and the import in one Ajustes, the same for whoever manages them', () => {
        expect(
            (vacations(true)?.children ?? []).map((item) => [
                item.title,
                toUrl(item.href),
            ]),
        ).toEqual([
            ['Resumen', '/admin/acme/vacations'],
            ['Solicitudes', '/admin/acme/vacations/requests'],
            ['Calendario', '/admin/acme/vacations/calendar'],
            ['Saldos', '/admin/acme/vacations/balances'],
            ['Ajustes', '/admin/acme/settings/tools/vacations'],
        ]);
    });

    it('is not there for a role that may not view them', () => {
        expect(vacations(false, false)).toBeUndefined();
    });

    it('lights each page by its own address', () => {
        const children = vacations(true)?.children ?? [];

        expect(activeChild(children, '/admin/acme/vacations')?.title).toBe(
            'Resumen',
        );
        expect(
            activeChild(children, '/admin/acme/vacations/requests')?.title,
        ).toBe('Solicitudes');
        expect(
            activeChild(children, '/admin/acme/vacations/import')?.title,
        ).toBe('Ajustes');
        expect(
            activeChild(children, '/admin/acme/vacations/policies/7/edit')
                ?.title,
        ).toBe('Ajustes');
        expect(
            activeChild(children, '/admin/acme/settings/tools/vacations')
                ?.title,
        ).toBe('Ajustes');
        expect(
            activeChild(children, '/admin/acme/vacations/requests/9')?.title,
        ).toBe('Solicitudes');
    });
});
