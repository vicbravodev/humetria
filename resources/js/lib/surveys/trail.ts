import type { BreadcrumbItem } from '@/types';
import { NAV_GROUPS } from '@/lib/nav-groups';

/** The breadcrumbs of a page of Encuestas: «Escucha › Encuestas › …», the tool linking to its list. */
export function surveysTrail(
    listHref: string,
    ...rest: BreadcrumbItem[]
): BreadcrumbItem[] {
    return [
        { title: NAV_GROUPS.listening },
        rest.length === 0
            ? { title: 'Encuestas' }
            : { title: 'Encuestas', href: listHref },
        ...rest,
    ];
}
