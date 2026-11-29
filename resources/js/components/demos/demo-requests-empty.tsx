import { Link } from '@inertiajs/react';
import { Inbox, SearchX } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { demoEmptyText, demoListQuery } from '@/lib/demo-requests';
import { index } from '@/routes/demo-requests';
import type { DemoFilters } from '@/types';

/** The inbox without requests: none at all, none in this state or none that the search and filters leave, these two with a way out. */
export default function DemoRequestsEmpty({
    filters,
}: {
    filters: DemoFilters;
}) {
    const narrowed = [
        filters.q.trim(),
        filters.origin,
        filters.owner,
        filters.size,
    ].some((value) => value !== undefined && value !== '');

    if (narrowed) {
        return (
            <EmptyState
                icon={SearchX}
                title="Ninguna solicitud coincide"
                action={
                    <Button asChild variant="outline">
                        <Link
                            href={index.url({
                                query: demoListQuery({
                                    status: filters.status,
                                    view: filters.view,
                                    q: '',
                                }),
                            })}
                        >
                            Quitar filtros
                        </Link>
                    </Button>
                }
            >
                Prueba con otro nombre, correo, empresa o WhatsApp, o quita un
                filtro.
            </EmptyState>
        );
    }

    if (filters.status !== 'all') {
        return (
            <EmptyState
                icon={Inbox}
                title="No hay solicitudes en este estado"
                action={
                    <Button asChild variant="outline">
                        <Link
                            href={index.url({
                                query: demoListQuery({
                                    ...filters,
                                    status: 'all',
                                }),
                            })}
                        >
                            Ver todas
                        </Link>
                    </Button>
                }
            >
                {demoEmptyText(filters.status)}
            </EmptyState>
        );
    }

    return (
        <EmptyState icon={Inbox} title="Aún no hay solicitudes">
            {demoEmptyText('all')}
        </EmptyState>
    );
}
