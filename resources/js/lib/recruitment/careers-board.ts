import type { CareersFilters } from '@/types';

/** The query of the job board, without what is empty: «Todas» is no filter. */
export function careersQuery(
    filters: CareersFilters,
): Partial<Record<keyof CareersFilters, string>> {
    const query: Partial<Record<keyof CareersFilters, string>> = {};

    for (const key of ['q', 'center', 'area', 'mode'] as const) {
        if (filters[key] !== '') {
            query[key] = filters[key];
        }
    }

    return query;
}

/** «3 vacantes». */
export function vacanciesCount(count: number): string {
    return count === 1 ? '1 vacante' : `${count} vacantes`;
}

/** «3 plazas»; null without an opening counted. */
export function openingsText(openings: number): string | null {
    if (openings === 0) {
        return null;
    }

    return openings === 1 ? '1 plaza' : `${openings} plazas`;
}
