import { Link } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { demoEmptyText, demoQuery } from '@/lib/demo-requests';
import { index } from '@/routes/demo-requests';
import type { DemoFilters } from '@/types';

/** The inbox without requests: none at all, none in this state, or none that matches the search (with a way out of it). */
export default function DemoRequestsEmpty({
    filters,
}: {
    filters: DemoFilters;
}) {
    if (filters.q.trim() !== '') {
        return (
            <EmptyState
                icon={Inbox}
                title="Ninguna solicitud coincide"
                action={
                    <Button asChild variant="outline">
                        <Link
                            href={index.url({
                                query: demoQuery(filters.status),
                            })}
                        >
                            Quitar búsqueda
                        </Link>
                    </Button>
                }
            >
                Prueba con otro nombre, empresa o correo.
            </EmptyState>
        );
    }

    return (
        <EmptyState
            icon={Inbox}
            title={
                filters.status === 'all'
                    ? 'Aún no hay solicitudes'
                    : 'No hay solicitudes en este estado'
            }
        >
            {demoEmptyText(filters.status)}
        </EmptyState>
    );
}
