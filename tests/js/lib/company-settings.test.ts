import { describe, expect, it } from 'vite-plus/test';

import { mainNavItems, navTrail } from '@/lib/app-navigation';
import { companySettingsItems, entryLit } from '@/lib/company-settings';
import { toUrl } from '@/lib/utils';
import type { NavTenant } from '@/types';
import { can } from '../support/tenant-can';

const acme = (
    manageMembers = true,
    type: 'company' | 'union' = 'company',
): NavTenant => ({
    slug: 'acme',
    role: 'owner',
    type,
    can: can(true, manageMembers),
});
const shape = (tenant: NavTenant) =>
    companySettingsItems(tenant).map((item) => [item.title, toUrl(item.href)]);

describe('companySettingsItems', () => {
    it("lists every setting of the company, in the order of Configuración's menu", () => {
        expect(shape(acme())).toEqual([
            ['Usuarios', '/admin/acme/members'],
            ['Roles y permisos', '/admin/acme/roles'],
            ['Marca', '/admin/acme/brand'],
            ['Inicio de sesión único', '/admin/acme/sso'],
            ['Canales de comunicación', '/admin/acme/channels'],
            ['Privacidad de resultados', '/admin/acme/privacy'],
            ['Plan y uso', '/admin/acme/plan'],
            ['Por herramienta', '/admin/acme/settings/tools'],
        ]);
    });

    it('is nothing for a role that may not manage the company', () => {
        expect(companySettingsItems(acme(false))).toEqual([]);
        expect(companySettingsItems(null)).toEqual([]);
    });

    it('leaves a union its people, roles, brand and plan: it has no tools, people to write to or sign-on of its own', () => {
        expect(shape(acme(true, 'union')).map(([title]) => title)).toEqual([
            'Usuarios',
            'Roles y permisos',
            'Marca',
            'Plan y uso',
        ]);
    });
});

describe('the sidebar entry «Configuración»', () => {
    const entry = mainNavItems(acme(), false).find(
        (item) => item.title === 'Configuración',
    );

    it('opens the first setting and claims the others', () => {
        expect(toUrl(entry?.href ?? '')).toBe('/admin/acme/members');
        expect((entry?.also ?? []).map(toUrl)).toEqual([
            '/admin/acme/roles',
            '/admin/acme/brand',
            '/admin/acme/sso',
            '/admin/acme/channels',
            '/admin/acme/privacy',
            '/admin/acme/plan',
            '/admin/acme/settings/tools',
        ]);
    });

    it('stays lit on every setting and the pages below them, and on nothing else', () => {
        const items = mainNavItems(acme(), false);
        const lit = (path: string) =>
            items
                .filter((item) => entryLit(item, items, path))
                .map((item) => item.title);

        expect(lit('/admin/acme/channels')).toEqual(['Configuración']);
        expect(lit('/admin/acme/roles/owner/edit')).toEqual(['Configuración']);
        expect(lit('/admin/acme/members/invite')).toEqual(['Configuración']);
        expect(lit('/admin/acme/employees')).toEqual(['Empleados']);
        // The panel opens its siblings: it is lit only on itself.
        expect(lit('/admin/acme')).toEqual(['Panel']);
        expect(lit('/admin/acme/channelsx')).toEqual([]);
    });

    it('names Configuración and the setting in the trail of each setting, the first one too', () => {
        const sections = [
            { label: 'Acme', items: mainNavItems(acme(), false) },
        ];
        const trail = (path: string) =>
            navTrail(sections, path).map(({ title, href }) => [
                title,
                href === undefined ? null : toUrl(href),
            ]);

        expect(trail('/admin/acme/channels')).toEqual([
            ['Configuración', '/admin/acme/members'],
            ['Canales de comunicación', null],
        ]);
        expect(trail('/admin/acme/members')).toEqual([
            ['Configuración', '/admin/acme/members'],
            ['Usuarios', null],
        ]);
        expect(trail('/admin/acme/employees')).toEqual([
            ['Acme', null],
            ['Empleados', null],
        ]);
    });
});
