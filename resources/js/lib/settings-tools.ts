import {
    BriefcaseBusiness,
    type LucideIcon,
    Receipt,
    UserPlus,
} from 'lucide-react';
import { hasModule } from '@/lib/modules';
import { setup as attendanceSetup } from '@/routes/tenant/attendance';
import { show as attendancePolicy } from '@/routes/tenant/attendance/policy';
import { evidence, poster } from '@/routes/tenant/complaints';
import { show as complaintsChannel } from '@/routes/tenant/complaints/channel';
import { index as complaintHandlers } from '@/routes/tenant/complaints/handlers';
import { index as disclosure } from '@/routes/tenant/disclosure';
import { show as expensesCatalogs } from '@/routes/tenant/expenses/catalogs';
import { index as expensesPolicies } from '@/routes/tenant/expenses/policies';
import { show as expensesSettings } from '@/routes/tenant/expenses/settings';
import { show as onboardingSettings } from '@/routes/tenant/onboarding/settings';
import { index as candidatePrivacy } from '@/routes/tenant/recruitment/privacy';
import { show as recruitmentSettings } from '@/routes/tenant/recruitment/settings';
import { edit as teleworkSettings } from '@/routes/tenant/telework/settings';
import { show as toolSettings } from '@/routes/tenant/tool-settings';
import { show as vacationsImport } from '@/routes/tenant/vacations/import';
import { index as vacationPolicies } from '@/routes/tenant/vacations/policies';
import { show as vacationSettings } from '@/routes/tenant/vacations/settings';
import type { NavItem, NavTenant } from '@/types';

/** The tools with settings of their own, by their module key: the address of their «Ajustes» (ToolSettings in PHP). */
export type SettingsToolKey =
    | 'onboarding'
    | 'recruitment'
    | 'attendance'
    | 'vacations'
    | 'expenses'
    | 'nom035'
    | 'nom037'
    | 'complaints';

/** A settings page of a tool, and whether the role sees it: with the permission it is seen with in the menu. */
export type SettingsLink = Pick<NavItem, 'title' | 'href' | 'also'> & {
    may: boolean;
};

export type SettingsTool = {
    key: SettingsToolKey;
    group:
        | 'Personas'
        | 'Tiempo'
        | 'Pagos'
        | 'Cumplimiento'
        | 'Escucha';
    name: string;
    /** The tool's own drawing (ToolIcon), or its menu entry's icon where it has none. */
    mark:
        | 'nom_035'
        | 'nom_037'
        | 'complaints'
        | 'attendance'
        | 'leave'
        | LucideIcon;
    /** What is set there, in the words of its own page. */
    about: string;
    links: SettingsLink[];
};

/** Personas: Reclutamiento and Ingresos, in the order the sidebar lists them. */
const peopleTools = ({ can, slug }: NavTenant): SettingsTool[] => [
    {
        key: 'recruitment',
        group: 'Personas',
        name: 'Reclutamiento',
        mark: BriefcaseBusiness,
        about: 'Cómo se publican y se evalúan las vacantes, y la privacidad de los candidatos.',
        links: [
            {
                title: 'Ajustes de reclutamiento',
                href: recruitmentSettings(slug),
                may: can.view_recruitment,
            },
            {
                title: 'Privacidad de candidatos',
                href: candidatePrivacy(slug),
                may: can.manage_candidate_privacy,
            },
        ],
    },
    {
        key: 'onboarding',
        group: 'Personas',
        name: 'Ingresos',
        mark: UserPlus,
        about: 'Los documentos que pide el expediente de cada persona nueva.',
        links: [
            {
                title: 'Ajustes de ingreso',
                href: onboardingSettings(slug),
                may: can.view_onboarding,
            },
        ],
    },
];

/** Tiempo: Asistencia and Vacaciones. */
const timeTools = ({ can, slug }: NavTenant): SettingsTool[] => [
    {
        key: 'attendance',
        group: 'Tiempo',
        name: 'Asistencia',
        mark: 'attendance',
        about: 'La política de toda la empresa y la puesta en marcha de cada centro: horarios, zonas y checadores.',
        links: [
            {
                title: 'Política',
                href: attendancePolicy(slug),
                may: can.view_attendance,
            },
            {
                title: 'Puesta en marcha',
                href: attendanceSetup(slug),
                may: can.manage_attendance,
            },
        ],
    },
    {
        key: 'vacations',
        group: 'Tiempo',
        name: 'Vacaciones',
        mark: 'leave',
        about: 'Los permisos sin saldo, los días que la empresa no trabaja, la semana laboral y las políticas por antigüedad.',
        links: [
            {
                title: 'Políticas',
                href: vacationPolicies(slug),
                may: can.view_vacations,
            },
            {
                title: 'Configuración',
                href: vacationSettings(slug),
                may: can.manage_vacations,
            },
            {
                title: 'Cargar saldos iniciales',
                href: vacationsImport(slug),
                may: can.manage_vacations,
            },
        ],
    },
];

/** Pagos, Cumplimiento and Escucha: Gastos, NOM-035, NOM-037 and Quejas. */
const otherTools = ({ can, slug }: NavTenant): SettingsTool[] => [
    {
        key: 'expenses',
        group: 'Pagos',
        name: 'Gastos',
        mark: Receipt,
        about: 'Quién aprueba, en qué plazos y en qué centros se piden gastos, los topes por categoría y los catálogos.',
        links: [
            {
                title: 'Ajustes',
                href: expensesSettings(slug),
                may: can.manage_expenses,
            },
            {
                title: 'Políticas',
                href: expensesPolicies(slug),
                may: can.manage_expenses,
            },
            {
                title: 'Catálogos',
                href: expensesCatalogs(slug),
                may: can.manage_expenses,
            },
        ],
    },
    {
        key: 'nom035',
        group: 'Cumplimiento',
        name: 'NOM-035',
        mark: 'nom_035',
        about: 'La política de prevención y lo que tus personas deben conocer en cada centro.',
        links: [
            {
                title: 'Política y difusión',
                href: disclosure(slug),
                may: can.view_disclosure,
            },
        ],
    },
    {
        key: 'nom037',
        group: 'Cumplimiento',
        name: 'NOM-037',
        mark: 'nom_037',
        about: 'Cada cuánto se revisan los lugares de teletrabajo y qué consentimiento aceptan las personas.',
        links: [
            {
                title: 'Ajustes de NOM-037',
                href: teleworkSettings(slug),
                may: can.manage_telework,
            },
        ],
    },
    {
        key: 'complaints',
        group: 'Escucha',
        name: 'Quejas',
        mark: 'complaints',
        about: 'El canal público de quejas y denuncias y quién atiende los casos (numeral 8.1 b).',
        links: [
            {
                title: 'Canal de quejas y denuncias',
                href: complaintsChannel(slug),
                also: [poster(slug), evidence(slug)],
                may: can.manage_complaint_channel,
            },
            {
                title: 'Quiénes atienden',
                href: complaintHandlers(slug),
                may: can.manage_complaint_channel,
            },
        ],
    },
];

/** Every tool with settings of its own, in the menu's order, each link with whether this role sees it. */
const catalog = (tenant: NavTenant): SettingsTool[] => [
    ...peopleTools(tenant),
    ...timeTools(tenant),
    ...otherTools(tenant),
];

/**
 * The settings each tool keeps where it is used, for the tools the company has, with only the pages the role sees: what
 * «Configuración › Por herramienta» and each tool's «Ajustes» list. Only links: no tool's form is repeated here.
 */
export const settingsTools = (tenant: NavTenant): SettingsTool[] =>
    catalog(tenant)
        .filter((tool) => hasModule(tenant, tool.key))
        .map((tool) => ({
            ...tool,
            links: tool.links.filter((link) => link.may),
        }))
        .filter((tool) => tool.links.length > 0);

/** One tool's settings, if the company has it and the role sees any of them. */
export const settingsTool = (
    tenant: NavTenant,
    key: string,
): SettingsTool | undefined =>
    settingsTools(tenant).find((tool) => tool.key === key);

/**
 * The tool's one «Ajustes», last in its submenu: it opens the page with its settings and stays lit on each of them (and
 * on the pages they claim). Nothing when the role sees none of them.
 */
export const settingsEntry = (
    tenant: NavTenant,
    key: SettingsToolKey,
): NavItem[] => {
    const tool = settingsTool(tenant, key);

    return tool === undefined
        ? []
        : [
              {
                  title: 'Ajustes',
                  href: toolSettings({ tenant: tenant.slug, tool: key }),
                  also: tool.links.flatMap((link) => [
                      link.href,
                      ...(link.also ?? []),
                  ]),
              },
          ];
};
