import { mainNavItems } from '@/lib/app-navigation';
import { handlesCasesOnly } from '@/lib/complaints-navigation';
import { toUrl } from '@/lib/utils';
import type { NavItem, NavTenant } from '@/types';

export type MobileTab =
    | { key: 'panel' | 'complaints'; title: string; item: NavItem }
    /** The inbox, with what waits in it as the item's `badge`. */
    | { key: 'pending'; title: 'Pendientes'; item: NavItem }
    | { key: 'more'; title: string };

/**
 * The phone's bottom bar: Panel, Pendientes (for whoever some source of pending work applies to, with its count) and
 * Más, which opens the whole menu; whoever only handles complaints gets its cases instead. Each tab appears only when the
 * sidebar of that role has it, so it is role-aware the same way.
 */
export function mobileTabs(
    tenant: NavTenant | null,
    isStaff: boolean,
    pending: number | null = null,
): MobileTab[] {
    const main = mainNavItems(tenant, isStaff, pending);
    const panel = main.find((item) => item.title === 'Panel');
    const inbox = main.find((item) => item.title === 'Pendientes');
    const cases =
        tenant !== null && handlesCasesOnly(tenant) ? main[0] : undefined;
    const tabs: MobileTab[] = [];

    if (panel !== undefined) {
        tabs.push({ key: 'panel', title: 'Panel', item: panel });
    }

    if (inbox !== undefined) {
        tabs.push({ key: 'pending', title: 'Pendientes', item: inbox });
    }

    if (cases !== undefined) {
        tabs.push({ key: 'complaints', title: 'Quejas', item: cases });
    }

    return [...tabs, { key: 'more', title: 'Más' }];
}

/**
 * The tab of the page the person is on, so the bar always shows where they are: Panel on the panel itself, Pendientes on
 * the inbox, Quejas on its cases (or a page below one), and Más on anything else the whole menu holds.
 */
export function currentTab(
    tabs: MobileTab[],
    isCurrentUrl: (url: string) => boolean,
    isCurrentOrParentUrl: (url: string) => boolean,
): MobileTab['key'] {
    const current = tabs.find((tab) => {
        switch (tab.key) {
            case 'panel':
                return isCurrentUrl(toUrl(tab.item.href));
            case 'pending':
            case 'complaints':
                return isCurrentOrParentUrl(toUrl(tab.item.href));
            default:
                return false;
        }
    });

    return current?.key ?? 'more';
}
