import type { BreadcrumbItem } from '@/types';
import { NAV_GROUPS } from '@/lib/nav-groups';

/** The trail of a Reclutamiento page: «Talento › Reclutamiento › …»; a level is a title or a title with its link. */
export function recruitmentTrail(
    ...levels: (string | BreadcrumbItem)[]
): BreadcrumbItem[] {
    return [
        { title: NAV_GROUPS.talent },
        { title: 'Reclutamiento' },
        ...levels.map((level) =>
            typeof level === 'string' ? { title: level } : level,
        ),
    ];
}
