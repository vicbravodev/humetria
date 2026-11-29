/**
 * The address of the same view without its search or its filters, and back on its first page: where «Quitar la
 * búsqueda» and «Quitar filtros» of an empty list go (EmptyState.md, «La acción»).
 */
export function withoutFilters(url: string, keys: readonly string[]): string {
    const address = new URL(url, 'http://localhost');

    for (const key of [...keys, 'page']) {
        address.searchParams.delete(key);
    }

    return `${address.pathname}${address.search}`;
}
