import { describe, expect, it } from 'vite-plus/test';
import { currentTab, mobileTabs } from '@/lib/mobile-tabs';
import { toUrl } from '@/lib/utils';
import { can, templateCan } from '../support/tenant-can';

type Role = 'owner' | 'hr' | 'viewer' | 'committee' | 'complaints';

const acme = (role: Role, allowed = true, type?: 'union') => ({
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

const shape = (tabs: ReturnType<typeof mobileTabs>) =>
    tabs.map((tab) =>
        tab.key === 'compliance' || tab.key === 'operation'
            ? [tab.title, tab.items.map((item) => item.title)]
            : tab.title,
    );

describe('mobileTabs', () => {
    it('folds the menu of whoever runs the company into Panel, Normas, Operación, Quejas and Más (board 40, named after the sidebar families), never more than five', () => {
        const tabs = mobileTabs(acme('owner'), false);

        expect(shape(tabs)).toEqual([
            'Panel',
            ['Normas', ['NOM-035', 'NOM-037', 'Ley Silla', 'Asistencia']],
            ['Operación', ['Empleados', 'Vacaciones', 'Gastos', 'Asistencia']],
            'Quejas',
            'Más',
        ]);
        expect(tabs.length).toBeLessThanOrEqual(5);
    });

    it('leaves Operación out for whoever has none of its tools, and for a union', () => {
        const noTools = {
            ...acme('owner'),
            can: {
                ...can(true, true),
                manage_organization: false,
                view_vacations: false,
                view_expenses: false,
                view_attendance: false,
            },
        };

        expect(
            shape(mobileTabs(noTools, false)).some(
                (tab) => Array.isArray(tab) && tab[0] === 'Operación',
            ),
        ).toBe(false);
    });

    it('leaves Quejas out for whoever neither handles complaints nor manages the channel', () => {
        expect(shape(mobileTabs(acme('viewer', false), false))).toEqual([
            'Panel',
            ['Normas', ['NOM-035', 'NOM-037', 'Ley Silla']],
            'Más',
        ]);
    });

    it('gives the Comisión its two standards and the outside handler its cases, as their menus do', () => {
        expect(shape(mobileTabs(acme('committee', false), false))).toEqual([
            ['Normas', ['NOM-037', 'Ley Silla']],
            'Más',
        ]);
        expect(shape(mobileTabs(acme('complaints'), false))).toEqual([
            'Quejas',
            'Más',
        ]);
    });

    it('keeps a union and someone outside any company to Panel and Más', () => {
        expect(shape(mobileTabs(acme('owner', true, 'union'), false))).toEqual([
            'Panel',
            'Más',
        ]);
        expect(shape(mobileTabs(null, false))).toEqual(['Panel', 'Más']);
        expect(shape(mobileTabs(null, true))).toEqual(['Más']);
    });
});

describe('currentTab', () => {
    const tabs = mobileTabs(acme('owner'), false);
    // As useCurrentUrl answers: the exact page, or the page or one below it.
    const at = (url: string) => ({
        exact: (href: string) => href === url,
        within: (href: string) => url === href || url.startsWith(`${href}/`),
    });
    const on = (url: string) => {
        const { exact, within } = at(url);

        return currentTab(tabs, exact, within);
    };

    it('marks Panel only on the panel itself, not on the pages below the company', () => {
        expect(on('/admin/acme')).toBe('panel');
        expect(on('/admin/acme/work-centers')).toBe('more');
    });

    it('marks Normas on any of its standards and on the pages below them', () => {
        expect(on('/admin/acme/seating')).toBe('compliance');
        expect(on('/admin/acme/attendance/schedules')).toBe('compliance');
    });

    it('marks Operación on its pages and on the ones below them', () => {
        expect(on('/admin/acme/employees')).toBe('operation');
        expect(on('/admin/acme/vacations/requests')).toBe('operation');
    });

    it('marks Quejas on its cases', () => {
        const complaints = tabs.find((tab) => tab.key === 'complaints');
        const href =
            complaints !== undefined && 'item' in complaints
                ? toUrl(complaints.item.href)
                : '';

        expect(on(href)).toBe('complaints');
        expect(on(`${href}/42`)).toBe('complaints');
    });

    it('marks Más on everything else the whole menu holds', () => {
        expect(on('/admin/acme/org-chart')).toBe('more');
    });
});
