import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { heldOvertime } from '@/lib/attendance-navigation';
import type { HeldOvertime } from '@/lib/attendance-navigation';
import type { NavTenant } from '@/types';

/** Shared by the sidebar, ⌘K and the trail, so all of them keep the same «Horas extra» between visits. */
let last: HeldOvertime | null = null;

/**
 * The company as the menu sees it: with what the role allows, not what the company's state leaves to change. A read-only
 * company has its writing permissions off, but it still reads and exports from the same pages. Whether it offers «Horas
 * extra» arrives after the page: meanwhile the last answer stays.
 */
export function useNavTenant(): NavTenant | null {
    const { auth, tenant, attendance_overtime, pending_inbox } =
        usePage().props;
    const overtime = heldOvertime(
        attendance_overtime,
        tenant === null ? null : { user: auth.user.id, tenant: tenant.slug },
        last,
    );

    useEffect(() => {
        last = overtime;
    }, [overtime]);

    return tenant === null
        ? null
        : {
              ...tenant,
              can: tenant.permissions,
              overtime: overtime?.offered ?? false,
              inbox: pending_inbox === true,
          };
}
