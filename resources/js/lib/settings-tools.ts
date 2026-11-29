import { hasModule } from '@/lib/modules';
import { setup as attendanceSetup } from '@/routes/tenant/attendance';
import { show as attendancePolicy } from '@/routes/tenant/attendance/policy';
import { show as complaintsChannel } from '@/routes/tenant/complaints/channel';
import { index as disclosure } from '@/routes/tenant/disclosure';
import { show as expensesCatalogs } from '@/routes/tenant/expenses/catalogs';
import { index as expensesPolicies } from '@/routes/tenant/expenses/policies';
import { show as expensesSettings } from '@/routes/tenant/expenses/settings';
import { edit as teleworkSettings } from '@/routes/tenant/telework/settings';
import { index as vacationPolicies } from '@/routes/tenant/vacations/policies';
import { show as vacationSettings } from '@/routes/tenant/vacations/settings';
import type { NavItem, NavTenant } from '@/types';

export type SettingsTool = {
    family: 'Cumple la norma' | 'Ordena tu operación';
    name: string;
    /** The tool's icon (ToolIcon); Gastos has no drawing of its own there yet and shows the receipt of its menu entry. */
    tool:
        | 'nom_035'
        | 'nom_037'
        | 'complaints'
        | 'attendance'
        | 'leave'
        | 'expenses';
    /** What is set there, in the words of its own page. */
    about: string;
    links: Pick<NavItem, 'title' | 'href'>[];
};

/**
 * «Configuración › Por herramienta»: the settings each tool keeps where it is used, for the tools the company has and the
 * role may change. Only links: no tool's form is repeated here.
 */
export const settingsTools = (tenant: NavTenant): SettingsTool[] => {
    const { can, slug } = tenant;
    const tools: [module: string, may: boolean, tool: SettingsTool][] = [
        [
            'nom035',
            can.manage_disclosure,
            {
                family: 'Cumple la norma',
                name: 'NOM-035',
                tool: 'nom_035',
                about: 'La política de prevención y lo que tus personas deben conocer en cada centro.',
                links: [
                    { title: 'Política y difusión', href: disclosure(slug) },
                ],
            },
        ],
        [
            'nom037',
            can.manage_telework,
            {
                family: 'Cumple la norma',
                name: 'NOM-037',
                tool: 'nom_037',
                about: 'Cada cuánto se revisan los lugares de teletrabajo y qué consentimiento aceptan las personas.',
                links: [
                    {
                        title: 'Ajustes de NOM-037',
                        href: teleworkSettings(slug),
                    },
                ],
            },
        ],
        [
            'complaints',
            can.manage_complaint_channel,
            {
                family: 'Cumple la norma',
                name: 'Canal de denuncias',
                tool: 'complaints',
                about: 'El canal público de quejas y denuncias y quién atiende los casos (numeral 8.1 b).',
                links: [
                    {
                        title: 'Canal de quejas y denuncias',
                        href: complaintsChannel(slug),
                    },
                ],
            },
        ],
        [
            'attendance',
            can.manage_attendance,
            {
                family: 'Ordena tu operación',
                name: 'Asistencia',
                tool: 'attendance',
                about: 'La política de toda la empresa y la puesta en marcha de cada centro: horarios, zonas y checadores.',
                links: [
                    { title: 'Política', href: attendancePolicy(slug) },
                    { title: 'Puesta en marcha', href: attendanceSetup(slug) },
                ],
            },
        ],
        [
            'vacations',
            can.manage_vacations,
            {
                family: 'Ordena tu operación',
                name: 'Vacaciones',
                tool: 'leave',
                about: 'Los permisos sin saldo, los días que la empresa no trabaja, la semana laboral y las políticas por antigüedad.',
                links: [
                    { title: 'Configuración', href: vacationSettings(slug) },
                    { title: 'Políticas', href: vacationPolicies(slug) },
                ],
            },
        ],
        [
            'expenses',
            can.manage_expenses,
            {
                family: 'Ordena tu operación',
                name: 'Gastos',
                tool: 'expenses',
                about: 'Quién aprueba, en qué plazos y en qué centros se piden gastos, los topes por categoría y los catálogos.',
                links: [
                    { title: 'Ajustes', href: expensesSettings(slug) },
                    { title: 'Políticas', href: expensesPolicies(slug) },
                    { title: 'Catálogos', href: expensesCatalogs(slug) },
                ],
            },
        ],
    ];

    return tools
        .filter(([module, may]) => may && hasModule(tenant, module))
        .map(([, , tool]) => tool);
};
