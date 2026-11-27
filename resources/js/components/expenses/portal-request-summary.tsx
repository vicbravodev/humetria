import { Badge } from '@/components/ui/badge';
import { pesosText } from '@/lib/expenses/pesos';
import { expenseStatusTone, withWhom } from '@/lib/expenses/status';
import { dateSpan } from '@/lib/leave/format';
import type { PortalExpenseDetail } from '@/types';

/** The head of a request: what and how much, where it stands and who has it, what is to be returned, and what the person wrote. */
export default function PortalRequestSummary({
    request,
}: {
    request: PortalExpenseDetail;
}) {
    const holder = withWhom(request.status, request.approver);

    return (
        <section aria-labelledby="expense-request" className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1
                    id="expense-request"
                    className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em]"
                >
                    {request.kindLabel} de{' '}
                    <span className="tabular-nums">
                        {pesosText(request.amount)}
                    </span>
                </h1>
                <Badge
                    variant={expenseStatusTone(
                        request.status,
                        request.statusLabel,
                    )}
                >
                    {request.statusLabel}
                </Badge>
            </div>
            {holder !== null && <p className="text-base">{holder}</p>}
            <dl className="grid gap-3 card p-4 text-base">
                <div className="grid gap-0.5">
                    <dt className="text-muted-foreground">Fechas</dt>
                    <dd>{dateSpan(request.startsOn, request.endsOn)}</dd>
                </div>
                {request.project !== null && (
                    <div className="grid gap-0.5">
                        <dt className="text-muted-foreground">Proyecto</dt>
                        <dd>{request.project}</dd>
                    </div>
                )}
                {request.returned !== null && (
                    <div className="grid gap-0.5">
                        <dt className="text-muted-foreground">Debe devolver</dt>
                        <dd className="font-semibold tabular-nums">
                            {pesosText(request.returned)}
                        </dd>
                    </div>
                )}
                <div className="grid gap-0.5">
                    <dt className="text-muted-foreground">Motivo</dt>
                    <dd className="break-words whitespace-pre-line">
                        {request.reason}
                    </dd>
                </div>
            </dl>
        </section>
    );
}
