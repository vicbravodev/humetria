import { NAV_GROUPS } from '@/lib/nav-groups';
import type { BreadcrumbItem } from '@/types';

/** The trail of an Asistencia page: «Tiempo › Asistencia › …», as Vacaciones; a level is a title or a title with its link. */
export function attendanceTrail(
    ...levels: (string | BreadcrumbItem)[]
): BreadcrumbItem[] {
    return [
        { title: NAV_GROUPS.time },
        { title: 'Asistencia' },
        ...levels.map((level) =>
            typeof level === 'string' ? { title: level } : level,
        ),
    ];
}
