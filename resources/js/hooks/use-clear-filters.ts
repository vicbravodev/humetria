import { usePage } from '@inertiajs/react';
import { withoutFilters } from '@/lib/clear-filters';

/** The address of the page on screen without these filters (the search by default), on its first page. */
export function useClearFilters(keys: readonly string[] = ['q']): string {
    return withoutFilters(usePage().url, keys);
}
