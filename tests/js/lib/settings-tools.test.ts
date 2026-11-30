import { describe, expect, it } from 'vite-plus/test';

import { settingsTools } from '@/lib/settings-tools';
import { toUrl } from '@/lib/utils';
import type { NavTenant } from '@/types';
import { can } from '../support/tenant-can';

const ALL = ['nom035', 'nom037', 'complaints', 'attendance', 'vacations'];
const acme = (modules: string[] = ALL, manage = true): NavTenant => ({
    slug: 'acme',
    role: 'owner',
    modules,
    can: can(manage, true),
});
const shape = (tenant: NavTenant) =>
    settingsTools(tenant).map((tool) => [
        tool.family,
        tool.name,
        tool.links.map((link) => [link.title, toUrl(link.href)]),
    ]);

describe('settingsTools', () => {
    it("lists each tool's settings by family, where they live in the tool", () => {
        expect(shape(acme())).toEqual([
            [
                'Cumple la norma',
                'NOM-035',
                [['Política y difusión', '/admin/acme/disclosure']],
            ],
            [
                'Cumple la norma',
                'NOM-037',
                [['Ajustes de NOM-037', '/admin/acme/telework/settings']],
            ],
            [
                'Cumple la norma',
                'Canal de denuncias',
                [
                    [
                        'Canal de quejas y denuncias',
                        '/admin/acme/complaints/channel',
                    ],
                ],
            ],
            [
                'Ordena tu operación',
                'Asistencia',
                [
                    ['Política', '/admin/acme/attendance/policy'],
                    ['Puesta en marcha', '/admin/acme/attendance/setup'],
                ],
            ],
            [
                'Ordena tu operación',
                'Vacaciones',
                [
                    ['Configuración', '/admin/acme/vacations/settings'],
                    ['Políticas', '/admin/acme/vacations/policies'],
                ],
            ],
        ]);
    });

    it('offers the settings of Gastos, after the other tools of the operation, where they live in Gastos', () => {
        expect(shape(acme([...ALL, 'expenses'])).at(-1)).toEqual([
            'Ordena tu operación',
            'Gastos',
            [
                ['Ajustes', '/admin/acme/expenses/settings'],
                ['Políticas', '/admin/acme/expenses/policies'],
                ['Catálogos', '/admin/acme/expenses/catalogs'],
            ],
        ]);
        expect(
            settingsTools(acme(['expenses'], false)).map((tool) => tool.name),
        ).toEqual([]);
    });

    it('leaves out the tools the company does not have', () => {
        expect(shape(acme(['attendance'])).map(([, name]) => name)).toEqual([
            'Asistencia',
        ]);
        expect(settingsTools(acme([]))).toEqual([]);
    });

    it('leaves out a tool whose settings the role may not change', () => {
        expect(
            settingsTools(acme(ALL, false)).map((tool) => tool.name),
        ).toEqual([]);
    });
});
