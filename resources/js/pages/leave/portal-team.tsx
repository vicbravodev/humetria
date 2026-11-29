import { Head } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import Pagination from '@/components/humetria/pagination';
import DecisionCard from '@/components/leave/decision-card';
import StateMessage from '@/components/worker-access/state-message';
import WorkerFrame from '@/components/worker-frame';
import { show } from '@/routes/portal/vacations';
import type { Paginated, TeamLeaveRequest } from '@/types';

/**
 * The requests of the person's team that wait for their answer, in usted: each one with where its days would come from,
 * to approve or to reject with a reason. Only what is theirs to answer.
 */
export default function LeavePortalTeam({
    slug,
    company,
    requests,
}: {
    slug: string;
    company: string;
    name: string;
    requests: Paginated<TeamLeaveRequest>;
}) {
    const empty = requests.total === 0;

    return (
        <WorkerFrame company={company} centered={empty} back={show.url(slug)}>
            <Head title="Solicitudes de mi equipo" />
            {empty ? (
                <StateMessage
                    icon={Inbox}
                    title="No tiene solicitudes por responder."
                >
                    Cuando alguien de su equipo pida días, lo verá aquí y le
                    avisaremos por correo.
                </StateMessage>
            ) : (
                <>
                    <div className="flex flex-col gap-2">
                        <h1 className="text-title-portal">
                            Solicitudes de mi equipo
                        </h1>
                        <p className="text-muted-foreground">
                            Las solicitudes que esperan su respuesta. Quien
                            pidió recibe un aviso con lo que usted decida.
                        </p>
                    </div>
                    <ul className="grid gap-3">
                        {requests.data.map((request) => (
                            <DecisionCard
                                key={request.id}
                                slug={slug}
                                request={request}
                            />
                        ))}
                    </ul>
                    <Pagination
                        page={requests}
                        label="Solicitudes de mi equipo"
                        pinned={false}
                        portal
                    />
                </>
            )}
        </WorkerFrame>
    );
}
