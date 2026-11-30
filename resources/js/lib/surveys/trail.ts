import type { BreadcrumbItem } from '@/types';

/** The breadcrumbs of a page of Encuestas: «Escucha a tu gente › Encuestas › …», the tool linking to its list. */
export function surveysTrail(
    listHref: string,
    ...rest: BreadcrumbItem[]
): BreadcrumbItem[] {
    return [
        { title: 'Escucha a tu gente' },
        rest.length === 0
            ? { title: 'Encuestas' }
            : { title: 'Encuestas', href: listHref },
        ...rest,
    ];
}
