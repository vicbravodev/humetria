import CorrectionDetail from '@/components/attendance/correction-detail';
import CorrectionList from '@/components/attendance/correction-list';
import QueueSplit from '@/components/attendance/queue-split';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { queuePosition } from '@/lib/attendance/correction-queue';
import { correctionsQuery } from '@/lib/attendance/corrections';
import { index } from '@/routes/tenant/attendance/corrections';
import type { CorrectionsProps } from '@/types';

/** The requests of one state: the list and, beside it or in its place, the one in view with its day and its decision. */
export default function CorrectionRequests({
    queue,
}: {
    queue: Extract<CorrectionsProps, { requests: unknown }>;
}) {
    const tenantSlug = useTenantSlug();
    const {
        requests,
        counts,
        selectedId,
        status,
        filters,
        detail,
        canResolve,
    } = queue;
    const page = requests.current_page;

    return (
        <QueueSplit
            back={index(tenantSlug, {
                query: {
                    ...correctionsQuery({ q: filters.q, status }),
                    ...(page > 1 ? { page: String(page) } : {}),
                },
            })}
            backLabel="Todas las solicitudes"
            list={
                <CorrectionList
                    counts={counts}
                    requests={requests}
                    selectedId={selectedId}
                    status={status}
                    q={filters.q}
                />
            }
            detail={
                detail === null ? null : (
                    <CorrectionDetail
                        detail={detail}
                        canResolve={canResolve}
                        pending={counts.pending}
                        place={{
                            position: queuePosition(requests, selectedId),
                            status,
                            q: filters.q,
                            page,
                        }}
                    />
                )
            }
        />
    );
}
