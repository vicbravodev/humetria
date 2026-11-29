import { Head } from '@inertiajs/react';
import { useState } from 'react';
import PortalAttention from '@/components/expenses/portal-attention';
import PortalRequestSheet from '@/components/expenses/portal-request-sheet';
import PortalRequests from '@/components/expenses/portal-requests';
import PortalTeamLink from '@/components/expenses/portal-team-link';
import { Button } from '@/components/ui/button';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { home } from '@/routes/worker';
import type {
    PortalNoInvoice,
    PortalPolicy,
    ExpenseOption,
    Paginated,
    PortalExpenseAttention,
    PortalExpenseRequest,
} from '@/types';

/**
 * «Mis gastos» in the person's portal, in usted: what they have asked for, and «Nueva solicitud» stuck to the foot, which
 * opens the form of an advance in a sheet. Where their center has Gastos off, only what they already asked for.
 */
export default function ExpensesPortal({
    slug,
    company,
    canAsk,
    today,
    teamPending,
    attention,
    requests,
    categories,
    caps,
    noInvoice,
    projects,
}: {
    slug: string;
    company: string;
    /** Whether their center has Gastos on, so they can ask for something new. */
    canAsk: boolean;
    /** Today as the company lives it, Y-m-d. */
    today: string;
    /** How many requests of their team wait for their answer. */
    teamPending: number;
    /** What waits on the person, the most urgent first, five at most. */
    attention: PortalExpenseAttention[];
    requests: Paginated<PortalExpenseRequest>;
    /** The categories in use of the company. */
    categories: ExpenseOption[];
    /** The caps of the person's policy, to ask why past one (C-17). */
    caps: PortalPolicy['caps'];
    noInvoice: PortalNoInvoice | null;
    /** The projects and clients in use of the company. */
    projects: ExpenseOption[];
}) {
    // Open for the number of requests it was opened at: a sent request changes it, so the sheet closes by itself.
    const [openedAt, setOpenedAt] = useState<number | null>(null);

    return (
        <WorkerFrame
            company={company}
            back={home.url(slug)}
            actions={
                canAsk ? (
                    <Button
                        className="h-14 w-full text-lg font-semibold"
                        onClick={() => setOpenedAt(requests.total)}
                    >
                        Nueva solicitud
                    </Button>
                ) : undefined
            }
        >
            <Head title="Mis gastos" />
            <h1 className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em]">
                Mis gastos
            </h1>
            {!canAsk && (
                <p className="mt-2 text-muted-foreground">
                    Su centro de trabajo ya no pide gastos aquí. Puede terminar
                    lo que ya solicitó.
                </p>
            )}
            <PortalTeamLink slug={slug} pending={teamPending} />
            <PortalAttention slug={slug} today={today} items={attention} />
            <PortalRequests slug={slug} requests={requests} />
            {canAsk && (
                <PortalRequestSheet
                    slug={slug}
                    today={today}
                    categories={categories}
                    policy={{ caps, noInvoice }}
                    projects={projects}
                    open={openedAt === requests.total}
                    onOpenChange={(open) =>
                        setOpenedAt(open ? requests.total : null)
                    }
                />
            )}
        </WorkerFrame>
    );
}
