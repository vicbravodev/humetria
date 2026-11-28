import { useState } from 'react';
import PortalRequestLine from '@/components/expenses/portal-request-line';
import TeamRejectDialog from '@/components/expenses/team-reject-dialog';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import Initials from '@/components/humetria/initials';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { dateSpan } from '@/lib/leave/format';
import { approve, file } from '@/routes/portal/expenses/team';
import type { TeamExpenseRequest } from '@/types';

/**
 * A request that waits for the manager: who asks, for what and how much, why, its lines (above the policy, what the SAT
 * said of each invoice) and at which of its levels it is, with the two answers.
 */
export default function TeamRequestCard({
    slug,
    request,
}: {
    slug: string;
    request: TeamExpenseRequest;
}) {
    const [rejecting, setRejecting] = useState(false);
    const what = `${request.kindLabel} de ${pesosWithCode(request.amount)}`;
    const span = dateSpan(request.startsOn, request.endsOn);

    return (
        <li className="flex flex-col gap-4 card p-5">
            <div className="flex items-center gap-3.5">
                <Initials name={request.name} className="size-10 text-sm" />
                <p className="flex min-w-0 flex-col">
                    <span className="text-base font-semibold">
                        {request.name}
                    </span>
                    <span className="text-base text-muted-foreground tabular-nums">
                        {what}
                    </span>
                </p>
            </div>
            <div className="flex flex-col gap-1">
                <p className="font-medium">{span}</p>
                <p className="text-base">{request.reason}</p>
                {request.project !== null && (
                    <p className="text-base text-muted-foreground">
                        Proyecto: {request.project}
                    </p>
                )}
                {request.levels > 1 && (
                    <p className="text-base text-muted-foreground">
                        Nivel {request.level} de {request.levels} de aprobación.
                    </p>
                )}
            </div>
            <ul aria-label="Conceptos" className="divide-y rounded-lg border">
                {request.lines.map((line) => (
                    <PortalRequestLine
                        key={line.id}
                        line={line}
                        href={(kind) =>
                            file.url(
                                {
                                    tenant: slug,
                                    request: request.id,
                                    line: line.id,
                                },
                                { query: { kind } },
                            )
                        }
                    />
                ))}
            </ul>
            <div className="flex flex-col gap-2 sm:flex-row">
                <ConfirmDialog
                    trigger={<Button size="lg">Aprobar</Button>}
                    title={`¿Aprobar la solicitud de ${request.name}?`}
                    description={`${what}: ${span}. Le avisaremos a quien siga.`}
                    confirmLabel="Sí, aprobar"
                    dismissLabel="Volver"
                    destructive={false}
                    form={approve.form({ tenant: slug, request: request.id })}
                    preserveScroll
                />
                <Button
                    type="button"
                    size="lg"
                    variant="outline"
                    onClick={() => setRejecting(true)}
                >
                    Rechazar
                </Button>
            </div>
            <TeamRejectDialog
                slug={slug}
                request={request}
                open={rejecting}
                onOpenChange={setRejecting}
            />
        </li>
    );
}
