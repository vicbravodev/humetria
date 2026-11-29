import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import TeamRejectDialog from '@/components/expenses/team-reject-dialog';
import TeamRequestSheet from '@/components/expenses/team-request-sheet';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { pesosText, pesosWithCode } from '@/lib/expenses/pesos';
import { dateSpan } from '@/lib/leave/format';
import { approve } from '@/routes/portal/expenses/team';
import type { TeamExpenseRequest } from '@/types';

/**
 * A request that waits for the manager (lienzo PortalJefe): who asks, for what and how much, at which level, whether
 * something goes above the policy and what it is in; the card opens all of it, and the two answers fill its foot.
 */
export default function TeamRequestCard({
    slug,
    request,
}: {
    slug: string;
    request: TeamExpenseRequest;
}) {
    const [rejecting, setRejecting] = useState(false);
    const [open, setOpen] = useState(false);
    const what = `${request.kindLabel} de ${pesosWithCode(request.amount)}`;
    const span = dateSpan(request.startsOn, request.endsOn);

    return (
        <li className="min-w-0 overflow-hidden card">
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="flex w-full flex-col gap-2 p-4 text-left transition-colors duration-fast ease-out hover:bg-accent/50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
            >
                <span className="flex items-start justify-between gap-2">
                    <span className="flex min-w-0 flex-col gap-0.5">
                        <span className="font-semibold">{request.name}</span>
                        <span className="break-words text-muted-foreground">
                            {request.kindLabel} · {request.reason}
                        </span>
                    </span>
                    <span className="flex shrink-0 items-center gap-1.5">
                        <span className="font-semibold whitespace-nowrap tabular-nums">
                            {pesosText(request.amount)}
                        </span>
                        <ChevronRight
                            aria-hidden
                            className="size-5 text-muted-foreground"
                        />
                    </span>
                </span>
                <span className="flex flex-wrap gap-1.5">
                    <Badge variant="secondary">
                        Nivel {request.level} de {request.levels}
                    </Badge>
                    {request.lines.some((line) => line.exceedsPolicy) && (
                        <Badge variant="warning">Excede la política</Badge>
                    )}
                </span>
                <span className="text-meta text-muted-foreground">
                    {request.lines
                        .map(
                            (line) =>
                                `${line.category} ${pesosText(line.amount)}`,
                        )
                        .join(' · ')}
                </span>
            </button>
            <div className="grid grid-cols-2 border-t">
                <Button
                    type="button"
                    variant="ghost"
                    className="h-[52px] rounded-none border-r text-base font-medium"
                    onClick={() => setRejecting(true)}
                >
                    Rechazar
                </Button>
                <ConfirmDialog
                    trigger={
                        <Button
                            variant="ghost"
                            className="h-[52px] rounded-none text-base font-semibold text-primary hover:text-primary"
                        >
                            Aprobar
                        </Button>
                    }
                    title={`¿Aprobar la solicitud de ${request.name}?`}
                    description={`${what}: ${span}. Le avisaremos a quien siga.`}
                    confirmLabel="Sí, aprobar"
                    dismissLabel="Volver"
                    destructive={false}
                    form={approve.form({ tenant: slug, request: request.id })}
                    preserveScroll
                />
            </div>
            <TeamRequestSheet
                slug={slug}
                request={request}
                open={open}
                onOpenChange={setOpen}
            />
            <TeamRejectDialog
                slug={slug}
                request={request}
                open={rejecting}
                onOpenChange={setRejecting}
            />
        </li>
    );
}
