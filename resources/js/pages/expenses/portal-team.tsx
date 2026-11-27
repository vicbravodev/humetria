import { Head } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import TeamRequestCard from '@/components/expenses/team-request-card';
import Pagination from '@/components/humetria/pagination';
import StateMessage from '@/components/worker-access/state-message';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { show } from '@/routes/portal/expenses';
import { home } from '@/routes/worker';
import type { Paginated, TeamExpenseRequest } from '@/types';

/**
 * The advances and reimbursements of the person's team that wait for their answer, in usted: each with its reason and its
 * lines, to approve or to reject with a reason. Only what is theirs to answer.
 */
export default function ExpensesPortalTeam({
    slug,
    company,
    ownExpenses,
    requests,
}: {
    slug: string;
    company: string;
    /** Whether the person asks for expenses themself: «Atrás» goes to «Mis gastos», otherwise to their start. */
    ownExpenses: boolean;
    requests: Paginated<TeamExpenseRequest>;
}) {
    const back = ownExpenses ? show.url(slug) : home.url(slug);

    if (requests.total === 0) {
        return (
            <WorkerFrame company={company} centered back={back}>
                <Head title="Gastos de mi equipo" />
                <StateMessage
                    icon={Inbox}
                    title="No tiene solicitudes por responder."
                >
                    Cuando alguien de su equipo pida un anticipo o un reembolso,
                    lo verá aquí y le avisaremos por correo.
                </StateMessage>
            </WorkerFrame>
        );
    }

    return (
        <WorkerFrame company={company} back={back}>
            <Head title="Gastos de mi equipo" />
            <div className="flex flex-col gap-2">
                <h1 className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em]">
                    Gastos de mi equipo
                </h1>
                <p className="text-muted-foreground">
                    Lo que espera su respuesta. Quien pidió recibe un aviso si
                    usted la rechaza.
                </p>
            </div>
            <ul className="grid gap-3">
                {requests.data.map((request) => (
                    <TeamRequestCard
                        key={request.id}
                        slug={slug}
                        request={request}
                    />
                ))}
            </ul>
            <Pagination
                page={requests}
                label="Gastos de mi equipo"
                pinned={false}
            />
        </WorkerFrame>
    );
}
