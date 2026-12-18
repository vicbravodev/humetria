import { describe, expect, it } from 'vite-plus/test';

import { mainNavItems, navTrail } from '@/lib/app-navigation';
import { companyNavItems } from '@/lib/area-navigation';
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
            ['Datos legales', '/admin/acme/legal'],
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
    const entry = companyNavItems(acme()).find(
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
            '/admin/acme/legal',
            '/admin/acme/plan',
            '/admin/acme/settings/tools',
        ]);
    });

    it('stays lit on every setting and the pages below them, and on nothing else', () => {
        const litIn =
            (items: ReturnType<typeof companyNavItems>) => (path: string) =>
                items
                    .filter((item) => entryLit(item, items, path))
                    .map((item) => item.title);
        const lit = litIn(companyNavItems(acme()));
        const daily = litIn(mainNavItems(acme(), false, 2));

        expect(lit('/admin/acme/channels')).toEqual(['Configuración']);
        expect(lit('/admin/acme/roles/owner/edit')).toEqual(['Configuración']);
        expect(lit('/admin/acme/members/invite')).toEqual(['Configuración']);
        expect(lit('/admin/acme/work-centers')).toEqual(['Centros de trabajo']);
        // The panel opens its siblings: it is lit only on itself, and Pendientes on its own page.
        expect(daily('/admin/acme')).toEqual(['Panel']);
        expect(daily('/admin/acme/pending')).toEqual(['Pendientes']);
        // Alone in its group (no inbox), the panel is still not the parent of every company page.
        const alone = litIn(mainNavItems(acme(), false, null));
        expect(alone('/admin/acme')).toEqual(['Panel']);
        expect(alone('/admin/acme/settings/tools/vacations')).toEqual([]);
        expect(alone('/admin/acme/work-centers')).toEqual([]);
        expect(lit('/admin/acme/channelsx')).toEqual([]);
        // «Por herramienta» lights it, but a tool's «Ajustes» below it is that tool's: only its entry is lit there.
        expect(lit('/admin/acme/settings/tools')).toEqual(['Configuración']);
        expect(lit('/admin/acme/settings/tools/vacations')).toEqual([]);
    });

    it('names Configuración and the setting in the trail of each setting, the first one too', () => {
        const sections = [
            { label: 'Acme', items: mainNavItems(acme(), false) },
            { label: 'Empresa', items: companyNavItems(acme()) },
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
        expect(trail('/admin/acme/work-centers')).toEqual([
            ['Empresa', null],
            ['Centros de trabajo', null],
        ]);
    });
});
