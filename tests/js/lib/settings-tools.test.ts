import { describe, expect, it } from 'vite-plus/test';

import {
    settingsEntry,
    settingsTool,
    settingsTools,
} from '@/lib/settings-tools';
import { toUrl } from '@/lib/utils';
import type { NavTenant } from '@/types';
import { can } from '../support/tenant-can';

const acme = (modules?: string[], manage = true): NavTenant => ({
    slug: 'acme',
    role: 'owner',
    ...(modules === undefined ? {} : { modules }),
    can: can(manage, true),
});
const shape = (tenant: NavTenant) =>
    settingsTools(tenant).map((tool) => [
        tool.group,
        tool.name,
        tool.links.map((link) => [link.title, toUrl(link.href)]),
    ]);
/** Whoever only reads the vacations: the policies, never their configuration or the import. */
const vacationsReader: NavTenant = {
    slug: 'acme',
    role: 'custom_1',
    can: {
        ...can(false, false),
        ...Object.fromEntries(
            Object.keys(can(false, false)).map((key) => [key, false]),
        ),
        view_vacations: true,
    },
};

describe('settingsTools', () => {
    it("lists each tool's settings by the menu's groups, where they live in the tool", () => {
        expect(shape(acme())).toEqual([
            [
                'Personas',
                'Reclutamiento',
                [
                    [
                        'Ajustes de reclutamiento',
                        '/admin/acme/recruitment/settings',
                    ],
                    [
                        'Privacidad de candidatos',
                        '/admin/acme/recruitment/privacy',
                    ],
                ],
            ],
            [
                'Personas',
                'Ingresos',
                [['Ajustes de ingreso', '/admin/acme/onboarding/settings']],
            ],
            [
                'Tiempo',
                'Asistencia',
                [
                    ['Política', '/admin/acme/attendance/policy'],
                    ['Puesta en marcha', '/admin/acme/attendance/setup'],
                ],
            ],
            [
                'Tiempo',
                'Vacaciones',
                [
                    ['Políticas', '/admin/acme/vacations/policies'],
                    ['Configuración', '/admin/acme/vacations/settings'],
                    ['Cargar saldos iniciales', '/admin/acme/vacations/import'],
                ],
            ],
            [
                'Pagos',
                'Gastos',
                [
                    ['Ajustes', '/admin/acme/expenses/settings'],
                    ['Políticas', '/admin/acme/expenses/policies'],
                    ['Catálogos', '/admin/acme/expenses/catalogs'],
                ],
            ],
            [
                'Cumplimiento',
                'NOM-035',
                [['Política y difusión', '/admin/acme/disclosure']],
            ],
            [
                'Cumplimiento',
                'NOM-037',
                [['Ajustes de NOM-037', '/admin/acme/telework/settings']],
            ],
            [
                'Escucha',
                'Quejas',
                [
                    [
                        'Canal de quejas y denuncias',
                        '/admin/acme/complaints/channel',
                    ],
                    ['Quiénes atienden', '/admin/acme/complaints/handlers'],
                ],
            ],
        ]);
    });

    it('leaves out the tools the company does not have', () => {
        expect(shape(acme(['attendance'])).map(([, name]) => name)).toEqual([
            'Asistencia',
        ]);
        expect(settingsTools(acme([]))).toEqual([]);
    });

    it('keeps to each link the permission it is seen with in the menu, and leaves out a tool with none the role may open', () => {
        expect(
            settingsTools(vacationsReader).map((tool) => [
                tool.name,
                tool.links.map((link) => link.title),
            ]),
        ).toEqual([['Vacaciones', ['Políticas']]]);
        expect(
            settingsTools({
                ...vacationsReader,
                can: { ...vacationsReader.can, view_vacations: false },
            }),
        ).toEqual([]);
    });
});

describe('settingsTool', () => {
    it('finds one tool of the company by its key, or nothing', () => {
        expect(settingsTool(acme(), 'vacations')?.name).toBe('Vacaciones');
        expect(settingsTool(acme(['attendance']), 'vacations')).toBeUndefined();
        expect(settingsTool(vacationsReader, 'expenses')).toBeUndefined();
    });
});

describe('settingsEntry', () => {
    it("is the tool's one «Ajustes», lit on each of its settings pages", () => {
        const [entry] = settingsEntry(vacationsReader, 'vacations');

        expect(entry?.title).toBe('Ajustes');
        expect(toUrl(entry?.href ?? '')).toBe(
            '/admin/acme/settings/tools/vacations',
        );
        expect((entry?.also ?? []).map(toUrl)).toEqual([
            '/admin/acme/vacations/policies',
        ]);
    });

    it('carries the pages the channel claims, so Ajustes stays lit on its poster and its evidence', () => {
        expect(
            (settingsEntry(acme(), 'complaints')[0]?.also ?? []).map(toUrl),
        ).toEqual([
            '/admin/acme/complaints/channel',
            '/admin/acme/complaints/poster',
            '/admin/acme/complaints/evidence',
            '/admin/acme/complaints/handlers',
        ]);
    });

    it('is nothing when the role may open none of its settings', () => {
        expect(settingsEntry(vacationsReader, 'expenses')).toEqual([]);
    });
});
