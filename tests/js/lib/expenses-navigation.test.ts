import { describe, expect, it } from 'vite-plus/test';

import { operationsNavItems } from '@/lib/tool-navigation';
import { toUrl } from '@/lib/utils';
import { templateCan } from '../support/tenant-can';
import type { NavTenant } from '@/types';

const acme = (role: 'owner' | 'viewer' | 'accounting' | 'committee') => ({
    slug: 'acme',
    role,
    can: templateCan(role),
});

const gastos = (tenant: NavTenant) =>
    operationsNavItems(tenant).find((item) => item.title === 'Gastos');

describe('Gastos in the sidebar', () => {
    it('opens under Ordena tu operación for whoever may view it, Contabilidad included', () => {
        for (const role of ['owner', 'viewer', 'accounting'] as const) {
            expect(toUrl(gastos(acme(role))?.href ?? '')).toBe(
                '/admin/acme/expenses',
            );
        }
    });

    it('stays out for whoever may not view it, for a union and for a company without the module', () => {
        expect(gastos(acme('committee'))).toBeUndefined();
        expect(gastos({ ...acme('owner'), type: 'union' })).toBeUndefined();
        expect(
            gastos({ ...acme('owner'), modules: ['vacations'] }),
        ).toBeUndefined();
    });

    it('offers the requests to whoever views it, and Ajustes, Políticas and Catálogos only to whoever manages it', () => {
        const children = (role: 'owner' | 'viewer' | 'accounting') =>
            gastos(acme(role))?.children?.map((child) => [
                child.title,
                toUrl(child.href),
            ]);

        expect(children('owner')).toEqual([
            ['Resumen', '/admin/acme/expenses'],
            ['Solicitudes', '/admin/acme/expenses/requests'],
            ['Ajustes', '/admin/acme/expenses/settings'],
            ['Políticas', '/admin/acme/expenses/policies'],
            ['Catálogos', '/admin/acme/expenses/catalogs'],
        ]);

        for (const role of ['viewer', 'accounting'] as const) {
            expect(children(role)).toEqual([
                ['Resumen', '/admin/acme/expenses'],
                ['Solicitudes', '/admin/acme/expenses/requests'],
            ]);
        }
    });

    it('is all Contabilidad has in Ordena tu operación', () => {
        expect(
            operationsNavItems(acme('accounting')).map((item) => item.title),
        ).toEqual(['Gastos']);
    });
});
