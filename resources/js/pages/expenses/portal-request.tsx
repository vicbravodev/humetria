import { Head } from '@inertiajs/react';
import PortalRequestLines from '@/components/expenses/portal-request-lines';
import PortalRequestSummary from '@/components/expenses/portal-request-summary';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { show } from '@/routes/portal/expenses';
import type { PortalExpenseDetail, PortalExpenseLine } from '@/types';

/** One request of the person in their portal, in usted: what they asked for, where it stands and who has it, and its lines. */
export default function ExpensesPortalRequest({
    slug,
    company,
    request,
    lines,
}: {
    slug: string;
    company: string;
    request: PortalExpenseDetail;
    lines: PortalExpenseLine[];
}) {
    return (
        <WorkerFrame company={company} back={show.url(slug)}>
            <Head title={`${request.kindLabel} · Mis gastos`} />
            <PortalRequestSummary request={request} />
            <PortalRequestLines lines={lines} />
        </WorkerFrame>
    );
}
