import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useClearFilters } from '@/hooks/use-clear-filters';

/**
 * The action of a list left empty by its search or its filters (EmptyState.md, «La acción»): the same view without them.
 * «Quitar la búsqueda» by default; «Quitar filtros» when it takes out more than the search.
 */
export default function ClearFiltersAction({
    keys = ['q'],
    label = 'Quitar la búsqueda',
}: {
    keys?: readonly string[];
    label?: string;
}) {
    const href = useClearFilters(keys);

    return (
        <Button variant="outline" asChild>
            <Link href={href} preserveScroll>
                {label}
            </Link>
        </Button>
    );
}
