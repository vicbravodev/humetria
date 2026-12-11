import { House, Inbox, type LucideIcon } from 'lucide-react';
import { dashboard } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editSecurity } from '@/routes/security';
import { dashboard as tenantDashboard } from '@/routes/tenant';
import { index as pendingIndex } from '@/routes/tenant/pending';
import {
    complaintCasesItems,
    handlesCasesOnly,
} from '@/lib/complaints-navigation';
import { hasModule } from '@/lib/modules';
import type { AreaKey } from '@/lib/nav-groups';
import { toPath } from '@/lib/utils';
import type { BreadcrumbItem, InCourse, NavItem, NavTenant } from '@/types';

export type { NavTenant } from '@/types';
export { complianceNavItems } from '@/lib/compliance-navigation';

/**
 * The company's daily pages, without a heading: the panel and, for whoever some source of pending work applies to
 * (`tenant.inbox`, known with the page; `pending` arrives later and is null until then), Pendientes with its count. The panel is drawn from the work centers: without them it is
 * not where anyone starts (StartRoute::PANEL_ALSO_NEEDS). A union has no inbox (its tools are a company's).
 */
const dailyItems = (tenant: NavTenant, pending: number | null): NavItem[] => [
    ...(tenant.can.view_dashboard && tenant.can.view_work_centers
        ? [
              {
                  title: 'Panel',
                  href: tenantDashboard(tenant.slug),
                  icon: House,
                  // Every page of the company hangs from its address: the panel is lit only on itself.
                  yields: [tenantDashboard(tenant.slug)],
              },
          ]
        : []),
    ...((pending !== null || tenant.inbox === true) && tenant.type !== 'union'
        ? [pendingItem(tenant, pending)]
        : []),
];

/** Pendientes, with its count once it has arrived: the entry is drawn before the count, so the menu doesn't shift. */
const pendingItem = (tenant: NavTenant, pending: number | null): NavItem => {
    const item: NavItem = {
        title: 'Pendientes',
        href: pendingIndex(tenant.slug),
        icon: Inbox,
    };

    return pending === null ? item : { ...item, badge: pending };
};

/**
 * The panel's first pages, as the sidebar and the ⌘K palette list them: Panel is the current company's, or /admin without
 * one, then Pendientes. A superadmin outside a company gets none: /admin sends them to Empresas, which is their start.
 * Whoever only handles complaints (the outside handler) sees its cases and nothing else of the company, Pendientes included.
 */
export const mainNavItems = (
    tenant: NavTenant | null,
    isStaff: boolean,
    pending: number | null = null,
): NavItem[] => {
    if (tenant === null) {
        return isStaff
            ? []
            : [{ title: 'Panel', href: dashboard(), icon: House }];
    }

    if (handlesCasesOnly(tenant)) {
        return hasModule(tenant, 'complaints')
            ? complaintCasesItems(tenant)
            : [];
    }

    return dailyItems(tenant, pending);
};

/**
 * The sidebar's "Siguiente obligación": when the soonest evaluation in course closes ("en 11 días", "mañana",
 * "hoy"); null without one.
 */
export const nextObligation = (
    inCourse: InCourse | null,
): { lead: string; when: string } | null => {
    if (inCourse === null || inCourse.daysLeft === null) {
        return null;
    }

    const days = inCourse.daysLeft;
    const when = days <= 0 ? 'hoy' : days === 1 ? 'mañana' : `en ${days} días`;

    return { lead: 'La próxima evaluación cierra', when };
};

const appearanceItem: NavItem = {
    title: 'Apariencia',
    href: editAppearance(),
    icon: null,
};

/** The settings pages; while impersonating only Apariencia, since the owner's own account is off limits. */
export const settingsNavItems = (impersonating: boolean): NavItem[] =>
    impersonating
        ? [appearanceItem]
        : [
              { title: 'Perfil', href: editProfile(), icon: null },
              { title: 'Seguridad', href: editSecurity(), icon: null },
              appearanceItem,
          ];

/** Where «Mi cuenta» in the user menu lands. */
export const settingsEntryHref = (impersonating: boolean): NavItem['href'] =>
    impersonating ? editAppearance() : editProfile();

/**
 * The sidebar's groups: the company's daily pages (no heading), the groups by area of HR («Empresa» last), and for
 * Humetría staff the console, the sales desk and the platform.
 */
export type NavSectionKey =
    | 'main'
    | AreaKey
    | 'console'
    | 'clients'
    | 'sales'
    | 'platform';

export type NavSection = {
    key?: NavSectionKey;
    label: string;
    items: NavItem[];
    /** The console's groups keep an icon beside their name; the company's groups by area have none (each entry has one). */
    icon?: LucideIcon;
};

/**
 * The top bar's trail when a page sets none: on a sidebar page, its section and its name ("Cumplimiento › NOM-035");
 * below one, a link back to it. A page that opens other pages (Panel) is never taken for their parent.
 */
export const navTrail = (
    sections: NavSection[],
    path: string,
): BreadcrumbItem[] => {
    const all = sections.flatMap(({ key, label, items }) =>
        items.map((item) => ({ key, label, item, url: toPath(item.href) })),
    );
    // A page of an entry with sections reads as the entry and the section: «Configuración › Canales de comunicación».
    for (const { item } of all) {
        const section = (item.sections ?? []).find(({ href }) => {
            const url = toPath(href);

            return path === url || path.startsWith(`${url}/`);
        });

        if (section !== undefined) {
            return [
                { title: item.title, href: item.href },
                { title: section.title },
            ];
        }
    }
    const exact = all.find(({ url }) => url === path);

    if (exact !== undefined) {
        // The daily pages head the menu without a group: their trail is the page alone, not «Acme › Panel».
        return exact.key === 'main'
            ? [{ title: exact.item.title }]
            : [{ title: exact.label }, { title: exact.item.title }];
    }

    const parent = all.find(
        ({ url }) =>
            path.startsWith(`${url}/`) &&
            !all.some((other) => other.url.startsWith(`${url}/`)),
    );

    return parent === undefined
        ? []
        : [{ title: parent.item.title, href: parent.item.href }];
};

/**
 * Which child of a sidebar entry is lit on a page: the one that is that page or claims it (`also`), or else the closest
 * one it, or a page it claims, hangs from (the dossier of a center lights "Centros", a policy's form lights "Ajustes").
 * One at most, so only one pill shows.
 */
export const activeChild = (
    children: NavItem[],
    path: string,
): NavItem | undefined => {
    const claims = (child: NavItem) =>
        [child.href, ...(child.also ?? [])].map((href) => toPath(href));

    return (
        children.find((child) => claims(child).includes(path)) ??
        children
            .flatMap((child) =>
                claims(child)
                    .filter((url) => path.startsWith(`${url}/`))
                    .map((url) => ({ child, url })),
            )
            .toSorted((a, b) => b.url.length - a.url.length)[0]?.child
    );
};
