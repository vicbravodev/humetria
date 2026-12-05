import { Clock } from 'lucide-react';
import type { PendingOwner } from '@/lib/pending-count';
import { settingsEntry } from '@/lib/settings-tools';
import {
    centers as attendanceCenters,
    index as attendanceIndex,
    report as attendanceReport,
} from '@/routes/tenant/attendance';
import { index as attendanceCorrections } from '@/routes/tenant/attendance/corrections';
import { index as attendanceOvertime } from '@/routes/tenant/attendance/overtime';
import { index as attendanceSchedules } from '@/routes/tenant/attendance/schedules';
import type { NavItem, NavTenant } from '@/types';

/**
 * The registro de jornada's entry: the week's overview, the centers with their zones and screens (each center lights it),
 * the people's correction requests, the days with overtime to authorize while somebody asks for it, their schedules, for whoever may manage it the report for the authority, and the
 * company's policy behind «Ajustes».
 */
export const attendance = (tenant: NavTenant): NavItem => ({
    title: 'Asistencia',
    href: attendanceIndex(tenant.slug),
    icon: Clock,
    children: [
        { title: 'Resumen', href: attendanceIndex(tenant.slug) },
        { title: 'Centros y zonas', href: attendanceCenters(tenant.slug) },
        { title: 'Correcciones', href: attendanceCorrections(tenant.slug) },
        ...(tenant.overtime === true
            ? [{ title: 'Horas extra', href: attendanceOvertime(tenant.slug) }]
            : []),
        { title: 'Horarios', href: attendanceSchedules(tenant.slug) },
        ...(tenant.can.manage_attendance
            ? [
                  {
                      title: 'Reporte para la autoridad',
                      href: attendanceReport(tenant.slug),
                  },
              ]
            : []),
        ...settingsEntry(tenant, 'attendance'),
    ],
});

/** Whether the menu offered «Horas extra» last, and to whom. */
export type HeldOvertime = PendingOwner & { offered: boolean };

/**
 * Whether the menu offers «Horas extra». The answer arrives after each page with the count of Pendientes (a deferred prop),
 * so meanwhile the entry keeps the last answer of the same person in the same company instead of going and coming back on
 * every visit; before the first, for someone else or outside a company it holds nothing.
 */
export function heldOvertime(
    loaded: boolean | undefined,
    owner: PendingOwner | null,
    held: HeldOvertime | null,
): HeldOvertime | null {
    if (owner === null) {
        return null;
    }

    if (loaded !== undefined) {
        return { ...owner, offered: loaded };
    }

    return held !== null &&
        held.user === owner.user &&
        held.tenant === owner.tenant
        ? held
        : null;
}
