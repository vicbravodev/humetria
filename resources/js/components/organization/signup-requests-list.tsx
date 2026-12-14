import { Link } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import SignupRequestsBulkBar from '@/components/organization/signup-requests-bulk-bar';
import SignupRequestsTable from '@/components/organization/signup-requests-table';
import { Button } from '@/components/ui/button';
import { useIdSelection } from '@/hooks/use-id-selection';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    requestsQuery,
    tabCountLine,
} from '@/lib/organization/signup-requests';
import { index as signupLinks } from '@/routes/tenant/employees/signup-links';
import { index as signupRequests } from '@/routes/tenant/employees/signup-requests';
import type {
    Paginated,
    PlanLimit,
    SignupRequestFilters,
    SignupRequestRow,
} from '@/types';

const EMPTY: Record<SignupRequestFilters['tab'], string> = {
    pending: 'No hay solicitudes por revisar',
    repeated: 'No hay solicitudes repetidas',
    approved: 'Aún no apruebas solicitudes',
    rejected: 'No hay solicitudes rechazadas',
};

/**
 * The requests of the tab shown, or why there are none and where to go: the links to share, or the list without the search. On «Por revisar» RH can tick those that need nothing from them
 * and approve or reject them at once.
 */
export default function SignupRequestsList({
    requests,
    filters,
    planLimit,
    onReview,
}: {
    requests: Paginated<SignupRequestRow>;
    filters: SignupRequestFilters;
    planLimit: PlanLimit | null;
    onReview: (request: SignupRequestRow) => void;
}) {
    const tenantSlug = useTenantSlug();
    const ticking = filters.tab === 'pending';
    const selection = useIdSelection(
        ticking
            ? requests.data
                  .filter((request) => request.batchable)
                  .map(({ id }) => id)
            : [],
    );

    if (requests.data.length === 0) {
        return (
            <EmptyState
                icon={Inbox}
                action={
                    <Button variant="outline" asChild>
                        {filters.q === '' ? (
                            <Link href={signupLinks(tenantSlug)}>
                                Ver enlaces
                            </Link>
                        ) : (
                            <Link
                                href={signupRequests(tenantSlug, {
                                    query: requestsQuery({
                                        tab: filters.tab,
                                        q: '',
                                        link: filters.link?.value ?? '',
                                    }),
                                })}
                            >
                                Quitar búsqueda
                            </Link>
                        )}
                    </Button>
                }
                title={
                    filters.q === ''
                        ? EMPTY[filters.tab]
                        : `Nadie coincide con «${filters.q}»`
                }
            >
                {filters.q === ''
                    ? 'Aquí aparecen las personas que se registran con un enlace de alta o su cartel con QR.'
                    : 'Busca por nombre, celular o correo.'}
            </EmptyState>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <SignupRequestsTable
                requests={requests.data}
                selection={ticking ? selection : null}
                onReview={onReview}
            />
            <SignupRequestsBulkBar
                chosen={selection.chosen}
                planLimit={planLimit}
                onDone={selection.clear}
            />
            <p className="text-meta text-muted-foreground">
                {tabCountLine(
                    filters.tab,
                    requests.data.length,
                    requests.total,
                )}
            </p>
        </div>
    );
}
