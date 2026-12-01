import {
    Activity,
    Calculator,
    ClipboardList,
    Factory,
    Gauge,
    KeyRound,
    Network,
    Settings,
    Users,
} from 'lucide-react';

import { attendance } from '@/lib/attendance-navigation';
import { companySettingsItems } from '@/lib/company-settings';
import {
    complaints,
    handlesCasesOnly,
    handlesOrManagesComplaints,
} from '@/lib/complaints-navigation';
import { expensesNavItems } from '@/lib/expenses-navigation';
import { vacationsNavItems } from '@/lib/leave-navigation';
import { hasModule } from '@/lib/modules';
import { onboardingNavItems } from '@/lib/onboarding-navigation';
import { recruitmentNavItems } from '@/lib/recruitment-navigation';
import { index as climate } from '@/routes/tenant/climate';
import { tools } from '@/routes/tenant/settings';
import { index as compensation } from '@/routes/tenant/compensation';
import { index as quickEstimates } from '@/routes/tenant/compensation/quick';
import { index as employees } from '@/routes/tenant/employees';
import { index as orgChart, quality } from '@/routes/tenant/org-chart';
import { index as pulse } from '@/routes/tenant/pulse';
import { index as surveys } from '@/routes/tenant/surveys';
import { index as workCenters } from '@/routes/tenant/work-centers';
import { index as workerAccess } from '@/routes/tenant/worker-access';
import type { NavItem, NavTenant } from '@/types';

/** A company's own people: not a union, nor whoever only handles complaints, whose cases are its whole menu. */
const companyStaff = (tenant: NavTenant): boolean =>
    tenant.type !== 'union' && !handlesCasesOnly(tenant);

/** A union's roster has no hierarchy, no climate and no pulse: those are a company's only. */
const inCompany = (tenant: NavTenant): boolean => tenant.type !== 'union';

/** A tool of a group: the module it needs (null: every company has it), whether the role may open it, and its entries. */
type Tool = [module: string | null, visible: boolean, items: () => NavItem[]];

/** Whoever may open the tool, in a company that has its module; nothing outside a company. */
const available = (
    tenant: NavTenant | null,
    tools: (tenant: NavTenant) => Tool[],
): NavItem[] =>
    tenant === null
        ? []
        : tools(tenant)
              .filter(
                  ([module, visible]) =>
                      visible && (module === null || hasModule(tenant, module)),
              )
              .flatMap(([, , items]) => items());

const one = (item: NavItem) => () => [item];

const orgChartItem = (tenant: NavTenant): NavItem => ({
    title: 'Organigrama',
    href: orgChart(tenant.slug),
    icon: Network,
    children: [
        { title: 'Organigrama', href: orgChart(tenant.slug) },
        { title: 'Lista', href: quality(tenant.slug) },
    ],
});

const compensationItem = (tenant: NavTenant): NavItem => ({
    title: 'Compensación',
    href: compensation(tenant.slug),
    icon: Calculator,
    children: [
        { title: 'Cotizador rápido', href: quickEstimates(tenant.slug) },
        { title: 'Compensación avanzada', href: compensation(tenant.slug) },
    ],
});

/**
 * «Personas»: the people (a union's are its members), the org chart, the new people's files and the people's keys and
 * invitations, which every company has whatever its tools.
 */
export const peopleNavItems = (tenant: NavTenant | null): NavItem[] =>
    available(tenant, (tenant) => [
        [
            null,
            tenant.can.manage_organization,
            one({
                title: inCompany(tenant) ? 'Empleados' : 'Agremiados',
                href: employees(tenant.slug),
                icon: Users,
            }),
        ],
        [
            'org_chart',
            tenant.can.view_org_chart && inCompany(tenant),
            () => [orgChartItem(tenant)],
        ],
        ['onboarding', inCompany(tenant), () => onboardingNavItems(tenant)],
        [
            null,
            tenant.can.view_worker_access && inCompany(tenant),
            one({
                title: 'Accesos',
                href: workerAccess(tenant.slug),
                icon: KeyRound,
            }),
        ],
    ]);

/** «Talento»: Reclutamiento. */
export const talentNavItems = (tenant: NavTenant | null): NavItem[] =>
    available(tenant, (tenant) => [
        ['recruitment', inCompany(tenant), () => recruitmentNavItems(tenant)],
    ]);

/** «Tiempo»: the registro de jornada and the vacations. */
export const timeNavItems = (tenant: NavTenant | null): NavItem[] =>
    available(tenant, (tenant) => [
        [
            'attendance',
            tenant.can.view_attendance && inCompany(tenant),
            () => [attendance(tenant)],
        ],
        ['vacations', companyStaff(tenant), () => vacationsNavItems(tenant)],
    ]);

/**
 * «Pagos»: Compensación and Gastos. Compensación is a union's too, for its side of the table: a union has every module, so
 * it keeps it.
 */
export const payNavItems = (tenant: NavTenant | null): NavItem[] =>
    available(tenant, (tenant) => [
        [
            'compensation',
            tenant.can.view_compensation,
            () => [compensationItem(tenant)],
        ],
        ['expenses', companyStaff(tenant), () => expensesNavItems(tenant)],
    ]);

/**
 * «Escucha»: Clima, Pulso, Encuestas and the complaints channel, for whoever may open each in a company that has its module
 * (the server keeps them from anyone else).
 */
export const listeningNavItems = (tenant: NavTenant | null): NavItem[] =>
    available(tenant, (tenant) => [
        [
            'climate',
            tenant.can.view_climate && inCompany(tenant),
            one({ title: 'Clima', href: climate(tenant.slug), icon: Gauge }),
        ],
        [
            'pulse',
            tenant.can.view_pulse && inCompany(tenant),
            one({ title: 'Pulso', href: pulse(tenant.slug), icon: Activity }),
        ],
        [
            'custom_surveys',
            tenant.can.view_surveys && inCompany(tenant),
            one({
                title: 'Encuestas',
                href: surveys(tenant.slug),
                icon: ClipboardList,
            }),
        ],
        [
            'complaints',
            companyStaff(tenant) && handlesOrManagesComplaints(tenant),
            () => [complaints(tenant)],
        ],
    ]);

/** The company's settings, behind one door: it opens the first and stays lit on the others. */
const settingsItem = (tenant: NavTenant): NavItem[] => {
    const [first, ...others] = companySettingsItems(tenant);

    return first === undefined
        ? []
        : [
              {
                  title: 'Configuración',
                  href: first.href,
                  icon: Settings,
                  also: others.map((item) => item.href),
                  // Each tool's «Ajustes» hangs from «Por herramienta», but it is lit in that tool's submenu.
                  yields: [tools(tenant.slug)],
                  sections: [first, ...others],
              },
          ];
};

/** «Empresa», last: the work centers (a union has none) and the company's settings. */
export const companyNavItems = (tenant: NavTenant | null): NavItem[] =>
    available(tenant, (tenant) => [
        [
            null,
            inCompany(tenant) && tenant.can.view_work_centers,
            one({
                title: 'Centros de trabajo',
                href: workCenters(tenant.slug),
                icon: Factory,
            }),
        ],
        [null, true, () => settingsItem(tenant)],
    ]);
