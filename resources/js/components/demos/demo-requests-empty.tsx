import { Link } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { demoEmptyText, demoQuery } from '@/lib/demo-requests';
import { index } from '@/routes/demo-requests';
import type { DemoFilters } from '@/types';

/** The inbox without requests: none at all, none in this state or none that matches the search, these two with a way out. */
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

    if (filters.status !== 'all') {
        return (
            <EmptyState
                icon={Inbox}
                title="No hay solicitudes en este estado"
                action={
                    <Button asChild variant="outline">
                        <Link href={index()}>Ver todas</Link>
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
