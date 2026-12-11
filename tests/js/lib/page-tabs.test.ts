import { describe, expect, it } from 'vite-plus/test';

import { navSections } from '@/lib/nav-sections';
import { pageTabs } from '@/lib/page-tabs';
import { toUrl } from '@/lib/utils';
import type { NavTenant } from '@/types';
import { can, templateCan } from '../support/tenant-can';

const owner: NavTenant = { slug: 'acme', role: 'owner', can: can(true, true) };
const sections = navSections({ tenant: owner, isStaff: false, pending: 0 });
const shown = (path: string) => {
    const tabs = pageTabs(sections, path);

    return tabs === null
        ? null
        : {
              group: tabs.group,
              entry: tabs.entry.title,
              tabs: tabs.tabs.map((tab) => [
                  tab.title,
                  toUrl(tab.href),
                  tab.active,
              ]),
          };
};

describe('pageTabs', () => {
    it('turns the pages of a menu entry into the tabs of each, the page’s own lit', () => {
        expect(shown('/admin/acme/expenses/requests')).toEqual({
            group: 'Pagos',
            entry: 'Gastos',
            tabs: [
                ['Resumen', '/admin/acme/expenses', false],
                ['Solicitudes', '/admin/acme/expenses/requests', true],
                ['Ajustes', '/admin/acme/settings/tools/expenses', false],
            ],
        });
    });

    it('lights the first tab on the page the entry opens', () => {
        expect(shown('/admin/acme/attendance')?.tabs[0]).toEqual([
            'Resumen',
            '/admin/acme/attendance',
            true,
        ]);
        expect(shown('/admin/acme/attendance')?.group).toBe('Tiempo');
    });

    it('draws none on a deeper page, which has a header of its own', () => {
        expect(shown('/admin/acme/attendance/centers/7')).toBeNull();
        expect(shown('/admin/acme/expenses/policies')).toBeNull();
    });

    it('draws none on a page of an entry without pages, nor outside the menu', () => {
        expect(shown('/admin/acme/employees')).toBeNull();
        expect(shown('/admin/acme')).toBeNull();
        expect(shown('/admin/settings/profile')).toBeNull();
    });

    it('draws none when the role sees a single page of the entry', () => {
        const handler: NavTenant = {
            slug: 'acme',
            role: 'complaints',
            can: { ...templateCan('complaints'), view_attendance: true },
        };
        const quejas = navSections({ tenant: handler, isStaff: false })
            .flatMap((section) => section.items)
            .find((item) => item.title === 'Quejas');

        expect(quejas?.children?.length ?? 0).toBeLessThan(2);
        expect(
            pageTabs(
                navSections({ tenant: handler, isStaff: false }),
                '/admin/acme/complaints/cases',
            ),
        ).toBeNull();
    });
});
