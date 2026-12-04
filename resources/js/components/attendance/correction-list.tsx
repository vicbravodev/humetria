import { Link } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import CorrectionListItem from '@/components/attendance/correction-list-item';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import { Button } from '@/components/ui/button';
import { CORRECTION_GRID } from '@/lib/attendance/correction-queue';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    correctionsQuery,
    resolvedShortcut,
} from '@/lib/attendance/corrections';
import { cn } from '@/lib/utils';
import { index } from '@/routes/tenant/attendance/corrections';
import type {
    CorrectionCounts,
    CorrectionRow,
    CorrectionStatus,
    Paginated,
} from '@/types';

const EMPTY: Record<CorrectionStatus, { title: string; text: string }> = {
    pending: {
        title: 'Nada por resolver',
        text: 'Cuando una persona pida corregir una marca desde «Mi semana» o desde Marcar, aparecerá aquí con su motivo.',
    },
    approved: {
        title: 'Sin solicitudes aprobadas',
        text: 'Las que apruebes quedan aquí, con la marca corregida en el registro de la persona.',
    },
    rejected: {
        title: 'Sin solicitudes rechazadas',
        text: 'Las que rechaces quedan aquí con tu nota; la persona la ve en «Mi semana».',
    },
};

/**
 * The requests of one state, a page at a time, the one in view marked (board CorreccionesLista): a table where the list has
 * the width (who, what they ask, how long it waits) and the same rows stacked beside the request in view; or what will
 * appear here. The server sends the oldest first: what waits more than three days is already at the top.
 */
export default function CorrectionList({
    requests,
    selectedId,
    status,
    q,
    counts,
}: {
    requests: Paginated<CorrectionRow>;
    selectedId: string | null;
    status: CorrectionStatus;
    q: string;
    counts: CorrectionCounts;
}) {
    const tenantSlug = useTenantSlug();
    const resolved = resolvedShortcut(counts);

    if (requests.total === 0) {
        return (
            <EmptyState
                icon={ClipboardCheck}
                action={
                    status === 'pending' && q === '' && resolved !== null ? (
                        <Button asChild variant="outline">
                            <Link
                                href={index(tenantSlug, {
                                    query: correctionsQuery({
                                        q: '',
                                        status: resolved.status,
                                    }),
                                })}
                            >
                                {resolved.label}
                            </Link>
                        </Button>
                    ) : undefined
                }
                title={q !== '' ? 'Nadie con ese nombre' : EMPTY[status].title}
            >
                {q !== ''
                    ? 'Revisa cómo lo escribiste o busca con otra parte del nombre.'
                    : EMPTY[status].text}
            </EmptyState>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <div className="@container overflow-hidden card">
                <div
                    aria-hidden
                    className={cn(
                        CORRECTION_GRID,
                        'hidden min-h-11 bg-muted text-caption text-muted-foreground @xl:grid',
                    )}
                >
                    <span>Persona</span>
                    <span>Qué pide</span>
                    <span>
                        {status === 'pending' ? 'Espera' : 'Cómo terminó'}
                    </span>
                </div>
                <ul aria-label="Solicitudes" className="divide-y @xl:border-t">
                    {requests.data.map((correction) => (
                        <CorrectionListItem
                            key={correction.id}
                            correction={correction}
                            selected={correction.id === selectedId}
                            at={{ q, status, page: requests.current_page }}
                        />
                    ))}
                </ul>
            </div>
            <Pagination
                page={requests}
                label="Páginas de solicitudes"
                pinned={false}
            />
        </div>
    );
}
