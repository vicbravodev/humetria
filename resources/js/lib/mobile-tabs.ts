import { complianceNavItems, mainNavItems } from '@/lib/app-navigation';
import { handlesCasesOnly } from '@/lib/complaints-navigation';
import {
    listeningNavItems,
    payNavItems,
    peopleNavItems,
    timeNavItems,
} from '@/lib/area-navigation';
import { toUrl } from '@/lib/utils';
import type { NavItem, NavTenant } from '@/types';

export type MobileTab =
    | { key: 'panel' | 'complaints'; title: string; item: NavItem }
    | { key: 'compliance' | 'operation'; title: string; items: NavItem[] }
    | { key: 'more'; title: string };

/** Empleados, Vacaciones, Gastos and Asistencia: what a company's day-to-day runs on, for whoever has their tools. A union has none of them here. */
function operationItems(
    tenant: NavTenant | null,
    compliance: NavItem[],
): NavItem[] {
    if (tenant === null || tenant.type === 'union') {
        return [];
    }

    const operations = [
        ...peopleNavItems(tenant),
        ...timeNavItems(tenant),
        ...payNavItems(tenant),
    ];

    return [
        operations.find(({ title }) => title === 'Empleados'),
        operations.find(({ title }) => title === 'Vacaciones'),
        operations.find(({ title }) => title === 'Gastos'),
        compliance.find(({ title }) => title === 'Asistencia'),
    ].filter((item) => item !== undefined);
}

/**
 * The phone's bottom bar (board 40, V4-Menu-Roles): Panel, Normas (the sidebar's "Cumple la norma"), Quejas and Más,
 * which opens the whole menu. Each tab appears only when the sidebar of that role has it, so it is role-aware the same way.
 */
export function mobileTabs(
    tenant: NavTenant | null,
    isStaff: boolean,
    inCourse = 0,
): MobileTab[] {
    const main = mainNavItems(tenant, isStaff);
    const compliance = [
        ...complianceNavItems(tenant, inCourse),
        ...timeNavItems(tenant).filter(({ title }) => title === 'Asistencia'),
    ];
    const panel = main.find((item) => item.title === 'Panel');
    const complaints =
        listeningNavItems(tenant).find((item) => item.title === 'Quejas') ??
        (tenant !== null && handlesCasesOnly(tenant) ? main[0] : undefined);

    const operation = operationItems(tenant, compliance);

    const tabs: MobileTab[] = [];

    if (panel !== undefined) {
        tabs.push({ key: 'panel', title: 'Panel', item: panel });
    }

    if (compliance.length > 0) {
        tabs.push({
            key: 'compliance',
            title: 'Normas',
            items: compliance,
        });
    }

    if (operation.length > 0) {
        tabs.push({ key: 'operation', title: 'Operación', items: operation });
    }

    if (complaints !== undefined) {
        tabs.push({ key: 'complaints', title: 'Quejas', item: complaints });
    }

    return [...tabs, { key: 'more', title: 'Más' }];
}

/**
 * The tab of the page the person is on, so the bar always shows where they are: Panel on the panel itself, Normas on any of
 * its standards (or a page below one), Quejas on its cases, and Más on anything else the whole menu holds.
 */
export function currentTab(
    tabs: MobileTab[],
    isCurrentUrl: (url: string) => boolean,
    isCurrentOrParentUrl: (url: string) => boolean,
): MobileTab['key'] {
    const within = (item: NavItem): boolean =>
        isCurrentOrParentUrl(toUrl(item.href)) ||
        (item.children ?? []).some((child) =>
            isCurrentOrParentUrl(toUrl(child.href)),
        );
    const current = tabs.find((tab) => {
        switch (tab.key) {
            case 'panel':
                return isCurrentUrl(toUrl(tab.item.href));
            case 'complaints':
                return within(tab.item);
            case 'compliance':
            case 'operation':
                return tab.items.some(within);
            default:
                return false;
        }
    });

    return current?.key ?? 'more';
}
