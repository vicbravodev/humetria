import PortalRequestRow from '@/components/expenses/portal-request-row';
import GroupHeading from '@/components/humetria/group-heading';
import GroupedList from '@/components/humetria/grouped-list';
import Pagination from '@/components/humetria/pagination';
import type { Paginated, PortalExpenseRequest } from '@/types';

/** What the person has asked for, the newest first, a few at a time, in one grouped list. */
export default function PortalRequests({
    slug,
    requests,
}: {
    slug: string;
    requests: Paginated<PortalExpenseRequest>;
}) {
    return (
        <section aria-labelledby="expense-requests" className="grid gap-3">
            <GroupHeading id="expense-requests">Sus solicitudes</GroupHeading>
            {requests.data.length === 0 ? (
                <p className="text-base text-muted-foreground">
                    Aún no ha pedido nada. Pida un anticipo antes de su viaje
                    con «Nueva solicitud»; aquí verá en qué paso va.
                </p>
            ) : (
                <GroupedList>
                    {requests.data.map((request) => (
                        <PortalRequestRow
                            key={request.id}
                            slug={slug}
                            request={request}
                        />
                    ))}
                </GroupedList>
            )}
            <Pagination
                page={requests}
                label="Sus solicitudes"
                previous="Ver más recientes"
                next="Ver más antiguas"
                pinned={false}
                portal
            />
        </section>
    );
}
