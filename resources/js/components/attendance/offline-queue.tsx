import OfflineMarkDetail from '@/components/attendance/offline-mark-detail';
import OfflineMarkList from '@/components/attendance/offline-mark-list';
import OfflineRejectedList from '@/components/attendance/offline-rejected-list';
import QueueSplit from '@/components/attendance/queue-split';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { correctionsQuery } from '@/lib/attendance/corrections';
import { index } from '@/routes/tenant/attendance/corrections';
import type { CorrectionsProps } from '@/types';

/**
 * The tabs of the marks made without a connection (criterio 5.4). «Sin conexión por verificar»: the list and, beside it
 * or in its place, the mark in view to verify or correct; «No aceptadas»: the deliveries that were turned away, read-only.
 */
export default function OfflineQueue({
    queue,
}: {
    queue: Extract<CorrectionsProps, { status: 'offline' | 'not_accepted' }>;
}) {
    const tenantSlug = useTenantSlug();

    if (queue.status === 'not_accepted') {
        return (
            <OfflineRejectedList
                deliveries={queue.offlineMarks}
                q={queue.filters.q}
            />
        );
    }

    const { offlineMarks, detail, selectedId, filters, canResolve } = queue;
    const page = offlineMarks.current_page;

    return (
        <QueueSplit
            back={index(tenantSlug, {
                query: {
                    ...correctionsQuery({ ...filters, status: 'offline' }),
                    ...(page > 1 ? { page: String(page) } : {}),
                },
            })}
            backLabel="Todas las marcas sin conexión"
            list={
                <OfflineMarkList
                    marks={offlineMarks}
                    selectedId={selectedId}
                    q={filters.q}
                    flags={filters.flags}
                    canResolve={canResolve}
                />
            }
            detail={
                detail === null ? null : (
                    <OfflineMarkDetail
                        detail={detail}
                        canResolve={canResolve}
                    />
                )
            }
        />
    );
}
