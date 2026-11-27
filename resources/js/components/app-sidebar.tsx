import { useCallback } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    Briefcase,
    Building2,
    Ear,
    HandCoins,
    type LucideIcon,
    ServerCog,
    Settings2,
    ShieldCheck,
} from 'lucide-react';
import CompanyMark from '@/components/company-mark';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { NextObligationCard } from '@/components/next-obligation-card';
import { TenantSwitcher } from '@/components/tenant-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import { useCloseMenuOnVisit } from '@/hooks/use-close-menu-on-visit';
import { useScrollEdges } from '@/hooks/use-scroll-edges';
import type { NavSectionKey } from '@/lib/app-navigation';
import { navSections } from '@/lib/nav-sections';
import { dashboard } from '@/routes';
import { dashboard as tenantDashboard } from '@/routes/tenant';

/** The icon of each family of tools, beside its name. */
const familyIcons: Partial<Record<NavSectionKey, LucideIcon>> = {
    compliance: ShieldCheck,
    listening: Ear,
    operations: Briefcase,
    admin: Settings2,
    console: Building2,
    sales: HandCoins,
    platform: ServerCog,
};

export function AppSidebar() {
    const { auth, inCourse } = usePage().props;
    const tenant = useNavTenant();
    const nav = useScrollEdges<HTMLDivElement>();
    const { setOpenMobile } = useSidebar();
    useCloseMenuOnVisit(
        useCallback(() => setOpenMobile(false), [setOpenMobile]),
    );
    const sections = navSections({
        tenant,
        isStaff: auth.isStaff,
        isSuperadmin: auth.isSuperadmin,
        inCourse: inCourse?.count ?? 0,
    });

    return (
        <Sidebar
            variant="inset"
            collapsible="icon"
            className="[view-transition-name:sidebar]"
        >
            <SidebarHeader className="px-3 pt-4 pb-4">
                <Link
                    href={
                        tenant === null
                            ? dashboard()
                            : tenantDashboard(tenant.slug)
                    }
                    prefetch
                    className="flex min-h-11 w-fit items-center rounded-md px-1.5 transition-[padding] duration-300 ease-drawer group-data-[collapsible=icon]:px-1.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <span className="flex items-center gap-2.5 group-data-[collapsible=icon]:hidden">
                        {/* Without a logo, only the initials: TenantSwitcher, right below, names the company. */}
                        <CompanyMark
                            initialsOnly
                            className="h-16"
                            humetriaClassName="h-7"
                        />
                        {/* Humetría staff outside any company: the platform console (pantalla Consola-Empresas). */}
                        {auth.isStaff && tenant === null && (
                            <span className="inline-flex h-[26px] items-center rounded-full bg-warning px-2.5 text-caption font-medium text-warning-foreground">
                                Consola
                            </span>
                        )}
                    </span>
                    <span className="hidden group-data-[collapsible=icon]:contents">
                        <CompanyMark kind="symbol" className="size-7" />
                    </span>
                </Link>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <TenantSwitcher />
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            {/* No scrollbar: the list fades where it continues. On a short screen the rows tighten to 36 px so it fits more often,
                each still touched 44 px tall (`touch-hit`, unclipped while the sidebar is open: folded, a row is 44 px anyway). */}
            <SidebarContent
                ref={nav}
                className="scroll-fade gap-4 px-1 [@media(min-width:768px)_and_(max-height:900px)]:gap-2 [@media(min-width:768px)_and_(max-height:900px)]:[&_[data-sidebar=menu-button]]:touch-hit [@media(min-width:768px)_and_(max-height:900px)]:[&_[data-sidebar=menu-button]]:h-9 [@media(min-width:768px)_and_(max-height:900px)]:group-data-[state=expanded]:[&_[data-sidebar=menu-button]]:overflow-visible"
            >
                {/* The company's own pages go without a heading; each family of tools under its name. */}
                {sections.map((section) =>
                    section.key === 'main' ? (
                        <NavMain key={section.label} items={section.items} />
                    ) : (
                        <NavMain
                            key={section.label}
                            label={section.label}
                            icon={
                                section.key === undefined
                                    ? undefined
                                    : familyIcons[section.key]
                            }
                            items={section.items}
                        />
                    ),
                )}
            </SidebarContent>

            <NextObligationCard />
            <SidebarFooter className="mx-3 border-t border-sidebar-border px-0 py-4 group-data-[collapsible=icon]:mx-1.5">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
