import type { BreadcrumbItem } from '@/types';

/** The trail of an Ingreso page: «Ordena tu operación › Ingresos › …»; a level is a title or a title with its link. */
export function onboardingTrail(
    ...levels: (string | BreadcrumbItem)[]
): BreadcrumbItem[] {
    return [
        { title: 'Ordena tu operación' },
        ...levels.map((level) =>
            typeof level === 'string' ? { title: level } : level,
        ),
    ];
}
