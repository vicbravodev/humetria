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

const keys = (tabs: ReturnType<typeof mobileTabs>) =>
    tabs.map((tab) => tab.key);

describe('mobileTabs', () => {
    it('gives whoever runs the company Panel, Pendientes with its count and Más', () => {
        const tabs = mobileTabs(acme('owner'), false, 4);
        const pending = tabs.find((tab) => tab.key === 'pending');

        expect(keys(tabs)).toEqual(['panel', 'pending', 'more']);
        expect(tabs.map((tab) => tab.title)).toEqual([
            'Panel',
            'Pendientes',
            'Más',
        ]);
        expect(
            pending !== undefined && 'item' in pending
                ? pending.item.badge
                : null,
        ).toBe(4);
    });

    it('leaves Pendientes out when no source of pending work applies to the person', () => {
        expect(keys(mobileTabs(acme('owner'), false, null))).toEqual([
            'panel',
            'more',
        ]);
        expect(keys(mobileTabs(acme('viewer', false), false))).toEqual([
            'panel',
            'more',
        ]);
    });

    it('gives the outside handler its cases, as its menu does, and never Pendientes', () => {
        expect(keys(mobileTabs(acme('complaints'), false, 2))).toEqual([
            'complaints',
            'more',
        ]);
    });

    it('keeps the Comisión, a union and someone outside any company to what they have, and Más', () => {
        expect(keys(mobileTabs(acme('committee', false), false))).toEqual([
            'more',
        ]);
        expect(
            keys(mobileTabs(acme('owner', true, 'union'), false, 1)),
        ).toEqual(['panel', 'more']);
        expect(keys(mobileTabs(null, false))).toEqual(['panel', 'more']);
        expect(keys(mobileTabs(null, true))).toEqual(['more']);
    });
});

describe('currentTab', () => {
    const tabs = mobileTabs(acme('owner'), false, 3);
    // As useCurrentUrl answers: the exact page, or the page or one below it.
    const on = (url: string, of = tabs) =>
        currentTab(
            of,
            (href) => href === url,
            (href) => url === href || url.startsWith(`${href}/`),
        );

    it('marks Panel only on the panel itself, not on the pages below the company', () => {
        expect(on('/admin/acme')).toBe('panel');
        expect(on('/admin/acme/work-centers')).toBe('more');
    });

    it('marks Pendientes on the inbox', () => {
        expect(on('/admin/acme/pending')).toBe('pending');
    });

    it('marks Quejas on the cases of whoever only handles them', () => {
        const handler = mobileTabs(acme('complaints'), false);
        const complaints = handler.find((tab) => tab.key === 'complaints');
        const href =
            complaints !== undefined && 'item' in complaints
                ? toUrl(complaints.item.href)
                : '';

        expect(on(href, handler)).toBe('complaints');
        expect(on(`${href}/42`, handler)).toBe('complaints');
    });

    it('marks Más on everything else the whole menu holds', () => {
        expect(on('/admin/acme/org-chart')).toBe('more');
        expect(on('/admin/acme/seating')).toBe('more');
    });
});
