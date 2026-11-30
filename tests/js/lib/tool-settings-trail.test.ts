import { describe, expect, it } from 'vite-plus/test';

import { settingsTool } from '@/lib/settings-tools';
import { toolSettingsTrail } from '@/lib/tool-settings-trail';
import { toUrl } from '@/lib/utils';
import type { NavTenant } from '@/types';
import { can } from '../support/tenant-can';

const acme = (handle = true): NavTenant => ({
    slug: 'acme',
    role: 'owner',
    can: { ...can(true, true), handle_complaints: handle },
});
const trail = (tenant: NavTenant, key: string) => {
    const tool = settingsTool(tenant, key);

    return tool === undefined
        ? []
        : toolSettingsTrail(tenant, tool).map(({ title, href }) => [
              title,
              href === undefined ? null : toUrl(href),
          ]);
};

describe('toolSettingsTrail', () => {
    it('reads «{Herramienta} › Ajustes», the tool linking to its entry in the menu', () => {
        expect(trail(acme(), 'vacations')).toEqual([
            ['Vacaciones', '/admin/acme/vacations'],
            ['Ajustes', null],
        ]);
        expect(trail(acme(), 'recruitment')).toEqual([
            ['Reclutamiento', '/admin/acme/recruitment/vacancies'],
            ['Ajustes', null],
        ]);
    });

    it('finds the entry by the tool, not by its name, so a renamed tool keeps its link', () => {
        const tool = settingsTool(acme(), 'vacations');
        const renamed =
            tool === undefined
                ? []
                : toolSettingsTrail(acme(), { ...tool, name: 'Descansos' });

        expect(
            renamed.map(({ title, href }) => [
                title,
                href === undefined ? null : toUrl(href),
            ]),
        ).toEqual([
            ['Descansos', '/admin/acme/vacations'],
            ['Ajustes', null],
        ]);
    });

    it('links Quejas where its entry opens: the cases, or the channel for whoever handles none', () => {
        expect(trail(acme(), 'complaints')[0]).toEqual([
            'Quejas',
            '/admin/acme/complaints',
        ]);
        expect(trail(acme(false), 'complaints')[0]).toEqual([
            'Quejas',
            '/admin/acme/complaints/channel',
        ]);
    });
});
