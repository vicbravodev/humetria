import type { BreadcrumbItem } from '@/types';
import { NAV_GROUPS } from '@/lib/nav-groups';

/** The trail of a Vacaciones page: «Tiempo › Vacaciones › …»; a level is a title or a title with its link. */
export function leaveTrail(
    ...levels: (string | BreadcrumbItem)[]
): BreadcrumbItem[] {
    return [
        { title: NAV_GROUPS.time },
        { title: 'Vacaciones' },
        ...levels.map((level) =>
            typeof level === 'string' ? { title: level } : level,
        ),
    ];
}
