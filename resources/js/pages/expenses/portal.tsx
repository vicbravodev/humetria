import { Head } from '@inertiajs/react';
import { useState } from 'react';
import PortalRequestSheet from '@/components/expenses/portal-request-sheet';
import PortalRequests from '@/components/expenses/portal-requests';
import PortalTeamLink from '@/components/expenses/portal-team-link';
import { Button } from '@/components/ui/button';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { home } from '@/routes/worker';
import type { ExpenseOption, Paginated, PortalExpenseRequest } from '@/types';

/**
 * «Mis gastos» in the person's portal, in usted: what they have asked for, and «Nueva solicitud» stuck to the foot, which
 * opens the form of an advance in a sheet.
 */
export default function ExpensesPortal({
    slug,
    company,
    today,
    teamPending,
    requests,
    categories,
    projects,
}: {
    slug: string;
    company: string;
    /** Today as the company lives it, Y-m-d. */
    today: string;
    /** How many requests of their team wait for their answer. */
    teamPending: number;
    requests: Paginated<PortalExpenseRequest>;
    /** The categories in use of the company. */
    categories: ExpenseOption[];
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
                <Button
                    className="h-14 w-full text-lg font-semibold"
                    onClick={() => setOpenedAt(requests.total)}
                >
                    Nueva solicitud
                </Button>
            }
        >
            <Head title="Mis gastos" />
            <h1 className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em]">
                Mis gastos
            </h1>
            <PortalTeamLink slug={slug} pending={teamPending} />
            <PortalRequests slug={slug} requests={requests} />
            <PortalRequestSheet
                slug={slug}
                today={today}
                categories={categories}
                projects={projects}
                open={openedAt === requests.total}
                onOpenChange={(open) =>
                    setOpenedAt(open ? requests.total : null)
                }
            />
        </WorkerFrame>
    );
}
