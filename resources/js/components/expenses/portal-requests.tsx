import PortalRequestRow from '@/components/expenses/portal-request-row';
import Pagination from '@/components/humetria/pagination';
import type { Paginated, PortalExpenseRequest } from '@/types';

/** What the person has asked for, the newest first, a few at a time. */
export default function PortalRequests({
    slug,
    requests,
}: {
    slug: string;
    requests: Paginated<PortalExpenseRequest>;
}) {
    return (
        <section aria-labelledby="expense-requests" className="grid gap-3">
            <h2 id="expense-requests" className="text-xl font-semibold">
                Sus solicitudes
            </h2>
            {requests.data.length === 0 ? (
                <p className="text-base text-muted-foreground">
                    Aún no ha pedido nada. Pida un anticipo antes de su viaje
                    con «Nueva solicitud»; aquí verá en qué paso va.
                </p>
            ) : (
                <ul className="divide-y card">
                    {requests.data.map((request) => (
                        <PortalRequestRow
                            key={request.id}
                            slug={slug}
                            request={request}
                        />
                    ))}
                </ul>
            )}
            <Pagination
                page={requests}
                label="Sus solicitudes"
                previous="Ver más recientes"
                next="Ver más antiguas"
                pinned={false}
            />
        </section>
    );
}
