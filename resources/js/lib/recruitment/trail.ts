import type { BreadcrumbItem } from '@/types';

/** The trail of a Reclutamiento page: «Ordena tu operación › Reclutamiento › …»; a level is a title or a title with its link. */
export function recruitmentTrail(
    ...levels: (string | BreadcrumbItem)[]
): BreadcrumbItem[] {
    return [
        { title: 'Ordena tu operación' },
        { title: 'Reclutamiento' },
        ...levels.map((level) =>
            typeof level === 'string' ? { title: level } : level,
        ),
    ];
}
