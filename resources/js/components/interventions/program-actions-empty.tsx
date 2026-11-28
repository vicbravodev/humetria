import { Link } from '@inertiajs/react';
import { ListChecks } from 'lucide-react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { tabHref } from '@/lib/interventions';
import type { ActionFilters, ProgramTools } from '@/types';

/**
 * The actions of the Programa when none shows: emptied by the filters, the way back without them; with none yet, whoever
 * manages goes to the rows, where each one adds its actions from its menu; whoever only reads waits for RH.
 */
export default function ProgramActionsEmpty({
    url,
    filters,
    tools,
}: {
    url: string;
    filters: ActionFilters;
    tools: ProgramTools | null;
}) {
    if (filters.item !== null || filters.status !== null) {
        return (
            <EmptyState
                icon={ListChecks}
                title="Ninguna acción coincide"
                action={
                    <ClearFiltersAction
                        keys={['item', 'status']}
                        label="Quitar filtros"
                    />
                }
            >
                Ninguna acción tiene esa fila o ese estado.
            </EmptyState>
        );
    }

    if (tools !== null) {
        return (
            <EmptyState
                icon={ListChecks}
                title="Sin acciones todavía"
                action={
                    <Button variant="outline" asChild>
                        <Link href={tabHref(url, 'rows')}>Ir a las filas</Link>
                    </Button>
                }
            >
                Agrega acciones desde el menú de cada fila del Programa.
            </EmptyState>
        );
    }

    return (
        <EmptyState icon={ListChecks} title="Sin acciones todavía">
            Cuando RH registre acciones aparecerán aquí.
        </EmptyState>
    );
}
