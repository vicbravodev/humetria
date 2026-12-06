import { describe, expect, it } from 'vite-plus/test';

import { activeChild } from '@/lib/app-navigation';
import { timeNavItems } from '@/lib/area-navigation';
import { heldOvertime } from '@/lib/attendance-navigation';
import { toUrl } from '@/lib/utils';
import { can } from '../support/tenant-can';

const acme = (
    manageOrganization = true,
    manageMembers = true,
    role: 'owner' | 'hr' | 'viewer' | 'committee' | 'complaints' = 'owner',
) => ({
    slug: 'acme',
    role,
    can: can(manageOrganization, manageMembers),
});

describe('the registro de jornada in the sidebar', () => {
    it('offers the registro de jornada to whoever may view it, with its corrections, under Tiempo', () => {
        const tenant = acme(false, false, 'viewer');
        const items = timeNavItems({
            ...tenant,
            can: { ...tenant.can, view_attendance: true },
        });
        const attendance = items.find((item) => item.title === 'Asistencia');

        expect(items.map((item) => item.title)).toEqual(['Asistencia']);
        expect(toUrl(attendance?.href ?? '')).toBe('/admin/acme/attendance');
        expect(
            (attendance?.children ?? []).map((item) => [
                item.title,
                toUrl(item.href),
            ]),
        ).toEqual([
            ['Resumen', '/admin/acme/attendance'],
            ['Centros y zonas', '/admin/acme/attendance/centers'],
            ['Correcciones', '/admin/acme/attendance/corrections'],
            ['Horarios', '/admin/acme/attendance/schedules'],
            ['Ajustes', '/admin/acme/settings/tools/attendance'],
        ]);
    });

    it('lights the centers on the centers and on each center of the registro, and the corrections on theirs', () => {
        const tenant = acme(false, false, 'viewer');
        const children =
            timeNavItems({
                ...tenant,
                can: { ...tenant.can, view_attendance: true },
            }).find((item) => item.title === 'Asistencia')?.children ?? [];

        expect(
            activeChild(children, '/admin/acme/attendance/centers')?.title,
        ).toBe('Centros y zonas');
        expect(
            activeChild(children, '/admin/acme/attendance/centers/c-1')?.title,
        ).toBe('Centros y zonas');
        expect(
            activeChild(children, '/admin/acme/attendance/corrections')?.title,
        ).toBe('Correcciones');
    });

    it('lights the schedules on their page, and Ajustes on the policy', () => {
        const tenant = acme(false, false, 'viewer');
        const children =
            timeNavItems({
                ...tenant,
                can: { ...tenant.can, view_attendance: true },
            }).find((item) => item.title === 'Asistencia')?.children ?? [];

        expect(
            activeChild(children, '/admin/acme/attendance/schedules')?.title,
        ).toBe('Horarios');
        expect(
            activeChild(children, '/admin/acme/attendance/policy')?.title,
        ).toBe('Ajustes');
    });

    it('offers the report for the authority, lit on its page, only to whoever may manage the registro', () => {
        const owner = acme(true, true, 'owner');
        const children =
            timeNavItems(owner).find((item) => item.title === 'Asistencia')
                ?.children ?? [];
        const viewer = acme(false, false, 'viewer');

        expect(children.at(-2)?.title).toBe('Reporte para la autoridad');
        expect(toUrl(children.at(-2)?.href ?? '')).toBe(
            '/admin/acme/attendance/report',
        );
        expect(
            activeChild(children, '/admin/acme/attendance/report')?.title,
        ).toBe('Reporte para la autoridad');
        expect(
            (
                timeNavItems({
                    ...viewer,
                    can: { ...viewer.can, view_attendance: true },
                }).find((item) => item.title === 'Asistencia')?.children ?? []
            ).map((item) => item.title),
        ).not.toContain('Reporte para la autoridad');
    });

    it('leaves it out for a role that cannot view it', () => {
        expect(
            timeNavItems(acme(false, false, 'committee')).map(
                (item) => item.title,
            ),
        ).not.toContain('Asistencia');
    });
});

describe('«Horas extra» in the sidebar', () => {
    it('offers «Horas extra», lit on its page, after Correcciones, only while somebody asks to authorize overtime', () => {
        const tenant = acme(false, false, 'viewer');
        const viewer = {
            ...tenant,
            can: { ...tenant.can, view_attendance: true },
        };
        const titles = (overtime?: boolean) =>
            (
                timeNavItems({
                    ...viewer,
                    ...(overtime === undefined ? {} : { overtime }),
                }).find((item) => item.title === 'Asistencia')?.children ?? []
            ).map((item) => item.title);
        const children =
            timeNavItems({ ...viewer, overtime: true }).find(
                (item) => item.title === 'Asistencia',
            )?.children ?? [];

        expect(titles(true)).toEqual([
            'Resumen',
            'Centros y zonas',
            'Correcciones',
            'Horas extra',
            'Horarios',
            'Ajustes',
        ]);
        expect(titles(false)).not.toContain('Horas extra');
        expect(titles()).not.toContain('Horas extra');
        expect(
            activeChild(children, '/admin/acme/attendance/overtime')?.title,
        ).toBe('Horas extra');
    });

    it('keeps whether it offers «Horas extra» between visits, for the same person in the same company, until the new answer arrives', () => {
        const ana = { user: 1, tenant: 'acme' };

        expect(heldOvertime(true, ana, null)).toEqual({
            ...ana,
            offered: true,
        });
        expect(heldOvertime(undefined, ana, { ...ana, offered: true })).toEqual(
            { ...ana, offered: true },
        );
        expect(heldOvertime(false, ana, { ...ana, offered: true })).toEqual({
            ...ana,
            offered: false,
        });
        expect(heldOvertime(undefined, ana, null)).toBeNull();
        expect(
            heldOvertime(
                undefined,
                { user: 2, tenant: 'acme' },
                { ...ana, offered: true },
            ),
        ).toBeNull();
        expect(
            heldOvertime(
                undefined,
                { user: 1, tenant: 'beta' },
                { ...ana, offered: true },
            ),
        ).toBeNull();
        expect(heldOvertime(true, null, { ...ana, offered: true })).toBeNull();
    });
});
