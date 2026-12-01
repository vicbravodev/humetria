import type { BreadcrumbItem } from '@/types';
import { NAV_GROUPS } from '@/lib/nav-groups';

/** The trail of an Ingreso page: «Personas › Ingresos › …»; a level is a title or a title with its link. */
export function onboardingTrail(
    ...levels: (string | BreadcrumbItem)[]
): BreadcrumbItem[] {
    return [
        { title: NAV_GROUPS.people },
        ...levels.map((level) =>
            typeof level === 'string' ? { title: level } : level,
        ),
    ];
}
