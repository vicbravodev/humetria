import { Building2, HandCoins, ServerCog } from 'lucide-react';
import {
    complianceNavItems,
    mainNavItems,
    type NavSection,
} from '@/lib/app-navigation';
import {
    companyNavItems,
    listeningNavItems,
    payNavItems,
    peopleNavItems,
    talentNavItems,
    timeNavItems,
} from '@/lib/area-navigation';
import { type AreaKey, NAV_GROUP_ICONS, NAV_GROUPS } from '@/lib/nav-groups';
import {
    clientNavItems,
    consoleNavItems,
    homeNavItems,
    platformNavItems,
    salesNavItems,
} from '@/lib/staff-navigation';
import type { NavItem, NavTenant } from '@/types';

type Options = {
    tenant: NavTenant | null;
    isStaff: boolean;
    /** The superadmin also sees the platform's users and its audit trail. */
    isSuperadmin?: boolean | undefined;
    /** Evaluations in course, counted on NOM-035. */
    inCourse?: number;
    /** What waits for the person in Pendientes; null when no source of pending work applies to them (no entry). */
    pending?: number | null | undefined;
    /** What the company's own pages are called in the trail: the company's name. */
    home?: string;
    /** Unread WhatsApp conversations, for whoever attends them (useConversationsUnread); null for anyone else (no entry). */
    conversations?: number | null | undefined;
};

/** Each group by area of HR, in the menu's order, with what the role may open in it. */
const areas = (
    tenant: NavTenant | null,
    inCourse: number,
): [AreaKey, NavItem[]][] => [
    ['people', peopleNavItems(tenant)],
    ['talent', talentNavItems(tenant)],
    ['time', timeNavItems(tenant)],
    ['pay', payNavItems(tenant)],
    ['compliance', complianceNavItems(tenant, inCourse)],
    ['listening', listeningNavItems(tenant)],
    ['company', companyNavItems(tenant)],
];

/**
 * The panel's pages in the groups the sidebar shows, the trail names and the ⌘K palette lists: the company's daily pages
 * (Panel and Pendientes, without a heading), then the groups by area of HR (Personas, Talento, Tiempo, Pagos,
 * Cumplimiento, Escucha, Empresa) and, for Humetría staff, the console, Ventas and Plataforma. A group the role has
 * nothing to open in is left out.
 */
export function navSections({
    tenant,
    isStaff,
    isSuperadmin = false,
    inCourse = 0,
    pending = null,
    home = 'Humetría',
    conversations = null,
}: Options): NavSection[] {
    const sections: NavSection[] = [
        {
            key: 'main',
            label: home,
            // Outside a company, staff's daily pages are the console's: the customers.
            items:
                tenant === null && isStaff
                    ? homeNavItems(isSuperadmin)
                    : mainNavItems(tenant, isStaff, pending),
        },
        ...areas(tenant, inCourse).map(([key, items]) => ({
            key,
            icon: NAV_GROUP_ICONS[key],
            label: NAV_GROUPS[key],
            items,
        })),
        ...staffSections(tenant, isStaff, { isSuperadmin, conversations }),
    ];

    return sections.filter((section) => section.items.length > 0);
}

/** Humetría staff's groups: the customers outside a company, or the whole console inside one, then sales and the platform. */
function staffSections(
    tenant: NavTenant | null,
    isStaff: boolean,
    {
        isSuperadmin,
        conversations,
    }: { isSuperadmin: boolean; conversations: number | null },
): NavSection[] {
    if (!isStaff) {
        return [];
    }

    const outside = tenant === null;

    return [
        // Outside a company the customers are the console's first group, under the overview.
        {
            key: 'clients',
            icon: Building2,
            label: 'Clientes',
            items: outside ? clientNavItems() : [],
        },
        // Inside a company staff still reach the whole console from one group.
        {
            key: 'console',
            icon: Building2,
            label: 'Consola',
            items: outside ? [] : consoleNavItems(isSuperadmin),
        },
        {
            key: 'sales',
            icon: HandCoins,
            label: 'Ventas',
            items: salesNavItems(isSuperadmin, conversations),
        },
        {
            key: 'platform',
            icon: ServerCog,
            label: 'Plataforma',
            items: platformNavItems(isSuperadmin),
        },
    ];
}
