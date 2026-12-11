import { describe, expect, it } from 'vite-plus/test';

import {
    activeChild,
    complianceNavItems,
    mainNavItems,
    navTrail,
    settingsEntryHref,
    settingsNavItems,
} from '@/lib/app-navigation';
import { peopleNavItems } from '@/lib/area-navigation';
import { toUrl } from '@/lib/utils';
import { can, templateCan } from '../support/tenant-can';

const acme = (
    manageOrganization = true,
    manageMembers = true,
    role: 'owner' | 'hr' | 'viewer' | 'committee' | 'complaints' = 'owner',
) => ({
    slug: 'acme',
    role,
    // The Comisión and the outside handler carry what the server gives their templates, nothing more.
    can:
        role === 'committee' || role === 'complaints'
            ? templateCan(role)
            : can(manageOrganization, manageMembers),
});
const titles = (
    tenant: ReturnType<typeof acme> | null,
    pending: number | null = 3,
) => mainNavItems(tenant, false, pending).map((item) => item.title);

describe('mainNavItems', () => {
    it("points Panel at the current company's panel", () => {
        const [panel] = mainNavItems(acme(), false);

        expect(panel?.title).toBe('Panel');
        expect(toUrl(panel?.href ?? '')).toBe('/admin/acme');
    });

    it('points Panel at /admin when there is no company, with nothing else', () => {
        expect(toUrl(mainNavItems(null, false)[0]?.href ?? '')).toBe('/admin');
        expect(titles(null)).toEqual(['Panel']);
    });

    it('leaves Panel out for a superadmin outside a company: /admin sends them to Empresas', () => {
        expect(mainNavItems(null, true)).toEqual([]);
    });

    it('keeps Panel and Pendientes for a superadmin inside a company they belong to', () => {
        expect(
            mainNavItems(acme(), true, 2).map((item) => toUrl(item.href)),
        ).toEqual(['/admin/acme', '/admin/acme/pending']);
    });

    it('lists Panel and, for whoever some source of pending work applies to, Pendientes with its count', () => {
        expect(titles(acme())).toEqual(['Panel', 'Pendientes']);
        expect(mainNavItems(acme(), false, 3)[1]?.badge).toBe(3);
        expect(titles(acme(false, false), 0)).toEqual(['Panel', 'Pendientes']);
        expect(
            mainNavItems(acme(), false, null).map((item) => item.title),
        ).toEqual(['Panel']);
        expect(mainNavItems(acme(), false).map((item) => item.title)).toEqual([
            'Panel',
        ]);
    });
});

describe('Pendientes before its count arrives', () => {
    it('keeps its row for whoever has an inbox, without a count until it arrives, so the menu does not move', () => {
        const pending = mainNavItems(
            { ...acme(), inbox: true },
            false,
            null,
        )[1];

        expect(pending?.title).toBe('Pendientes');
        expect(pending?.badge).toBeUndefined();
    });

    it('leaves it out for whoever has no inbox, and for a union', () => {
        expect(
            mainNavItems({ ...acme(), inbox: false }, false, null).map(
                (item) => item.title,
            ),
        ).toEqual(['Panel']);
        expect(
            mainNavItems(
                { ...acme(), inbox: true, type: 'union' },
                false,
                null,
            ).map((item) => item.title),
        ).toEqual(['Panel']);
    });
});

describe('mainNavItems for the committee', () => {
    it('shows nothing without pending work: its pages are its standards', () => {
        expect(titles(acme(false, false, 'committee'), null)).toEqual([]);
    });
});

describe('complianceNavItems', () => {
    it('offers NOM-035, NOM-037 and Ley Silla inside a company, to every role but the committee (which has no NOM-035)', () => {
        expect(
            complianceNavItems(acme(false, false)).map((item) => [
                item.title,
                toUrl(item.href),
            ]),
        ).toEqual([
            ['NOM-035', '/admin/acme/campaigns'],
            ['NOM-037', '/admin/acme/telework'],
            ['Ley Silla', '/admin/acme/seating'],
        ]);
    });

    it('offers nothing outside a company', () => {
        expect(complianceNavItems(null)).toEqual([]);
    });

    // Behavior defined by NOM-037's entry page (it was empty while NOM-037 had no page).
    it('offers the committee only NOM-037 and Ley Silla', () => {
        expect(
            complianceNavItems(acme(false, false, 'committee')).map(
                (item) => item.title,
            ),
        ).toEqual(['NOM-037', 'Ley Silla']);
    });

    it('hides Ley Silla from a role that cannot view it', () => {
        const tenant = acme(false, false);

        expect(
            complianceNavItems({
                ...tenant,
                can: { ...tenant.can, view_seating: false },
            }).map((item) => item.title),
        ).toEqual(['NOM-035', 'NOM-037']);
    });

    it('lists the NOM-037 sub-links the role may open', () => {
        const subLinks = (tenant: ReturnType<typeof acme>) =>
            (
                complianceNavItems(tenant).find(
                    (item) => item.title === 'NOM-037',
                )?.children ?? []
            ).map((item) => [item.title, toUrl(item.href)]);

        expect(subLinks(acme(true, true, 'owner'))).toEqual([
            ['Centros', '/admin/acme/telework'],
            ['Documentos', '/admin/acme/telework/documents'],
            ['Capacitación', '/admin/acme/telework/trainings'],
            ['Avisos', '/admin/acme/telework/notices'],
            ['Ajustes', '/admin/acme/settings/tools/nom037'],
        ]);
        expect(subLinks(acme(false, false, 'viewer'))).toEqual([
            ['Centros', '/admin/acme/telework'],
            ['Documentos', '/admin/acme/telework/documents'],
        ]);
    });

    it('lists the NOM-035 sub-links for who may read each: evaluations, Programas and the Ajustes with its policy and disclosure', () => {
        const subLinks = (tenant: ReturnType<typeof acme>) =>
            (
                complianceNavItems(tenant).find(
                    (item) => item.title === 'NOM-035',
                )?.children ?? []
            ).map((item) => [item.title, toUrl(item.href)]);
        const tenant = acme(true, true, 'owner');
        const without = (can: Partial<typeof tenant.can>) => ({
            ...tenant,
            can: { ...tenant.can, ...can },
        });

        expect(subLinks(tenant)).toEqual([
            ['Evaluaciones', '/admin/acme/campaigns'],
            ['Programas', '/admin/acme/programs'],
            ['Ajustes', '/admin/acme/settings/tools/nom035'],
        ]);
        expect(subLinks(without({ view_interventions: false }))).toEqual([
            ['Evaluaciones', '/admin/acme/campaigns'],
            ['Ajustes', '/admin/acme/settings/tools/nom035'],
        ]);
        expect(subLinks(without({ view_disclosure: false }))).toEqual([
            ['Evaluaciones', '/admin/acme/campaigns'],
            ['Programas', '/admin/acme/programs'],
        ]);
        expect(
            subLinks(
                without({ view_interventions: false, view_disclosure: false }),
            ),
        ).toEqual([]);
    });

    it('counts the evaluations in course on NOM-035', () => {
        expect(complianceNavItems(acme(), 2)[0]?.badge).toBe(2);
        expect(complianceNavItems(acme(), 2)[1]?.badge).toBeUndefined();
        expect(complianceNavItems(acme())[0]?.badge).toBe(0);
    });
});

describe('settingsNavItems', () => {
    it('lists profile, security and appearance for the owner themselves', () => {
        expect(settingsNavItems(false).map((item) => item.title)).toEqual([
            'Perfil',
            'Seguridad',
            'Apariencia',
        ]);
    });

    it("leaves only appearance while impersonating: the owner's account is not the superadmin's to touch", () => {
        expect(settingsNavItems(true).map((item) => item.title)).toEqual([
            'Apariencia',
        ]);
    });
});

describe('settingsEntryHref', () => {
    it('opens profile, or appearance while impersonating', () => {
        expect(toUrl(settingsEntryHref(false))).toBe('/admin/settings/profile');
        expect(toUrl(settingsEntryHref(true))).toBe(
            '/admin/settings/appearance',
        );
    });
});

describe('navTrail', () => {
    const sections = [
        {
            key: 'main' as const,
            label: 'Acme',
            items: mainNavItems(acme(), false, 2),
        },
        { label: 'Personas', items: peopleNavItems(acme()) },
        { label: 'Cumplimiento', items: complianceNavItems(acme()) },
    ];

    it('names the section and the page on a page of the sidebar', () => {
        expect(navTrail(sections, '/admin/acme/employees')).toEqual([
            { title: 'Personas' },
            { title: 'Empleados' },
        ]);
    });

    it('links back to the sidebar page a deeper page hangs from', () => {
        const [crumb, ...rest] = navTrail(sections, '/admin/acme/campaigns/7');

        expect(crumb?.title).toBe('NOM-035');
        expect(toUrl(crumb?.href ?? '')).toBe('/admin/acme/campaigns');
        expect(rest).toEqual([]);
    });

    it('names only the page on a daily page, which has no heading in the sidebar', () => {
        expect(navTrail(sections, '/admin/acme')).toEqual([{ title: 'Panel' }]);
        expect(navTrail(sections, '/admin/acme/pending')).toEqual([
            { title: 'Pendientes' },
        ]);
    });

    it('does not take the Panel for the parent of every company page', () => {
        expect(navTrail(sections, '/admin/acme/unknown')).toEqual([]);
    });

    it('has nothing to say outside the sidebar', () => {
        expect(navTrail(sections, '/admin/settings/profile')).toEqual([]);
    });
});

describe('activeChild', () => {
    const children = [
        { title: 'Centros', href: '/admin/acme/telework' },
        { title: 'Documentos', href: '/admin/acme/telework/documents' },
    ];

    it('lights the child of the page itself', () => {
        expect(
            activeChild(children, '/admin/acme/telework/documents')?.title,
        ).toBe('Documentos');
        expect(activeChild(children, '/admin/acme/telework')?.title).toBe(
            'Centros',
        );
    });

    it('lights the closest child a deeper page hangs from', () => {
        expect(
            activeChild(children, '/admin/acme/telework/centers/7/dossier')
                ?.title,
        ).toBe('Centros');
        expect(
            activeChild(children, '/admin/acme/telework/documents/3')?.title,
        ).toBe('Documentos');
    });

    it('lights none outside them', () => {
        expect(activeChild(children, '/admin/acme/campaigns')).toBeUndefined();
        expect(
            activeChild(children, '/admin/acme/teleworkers'),
        ).toBeUndefined();
    });
});
