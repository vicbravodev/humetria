import PortalRequestLine from '@/components/expenses/portal-request-line';
import BottomSheet from '@/components/humetria/bottom-sheet';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { dateSpan } from '@/lib/leave/format';
import { file } from '@/routes/portal/expenses/team';
import type { TeamExpenseRequest } from '@/types';

/** A request of the team opened from its card: for which days, why, for which project, and each line with its receipts. */
export default function TeamRequestSheet({
    slug,
    request,
    open,
    onOpenChange,
}: {
    slug: string;
    request: TeamExpenseRequest;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <BottomSheet
            open={open}
            onOpenChange={onOpenChange}
            title={request.name}
            description={`${request.kindLabel} de ${pesosWithCode(request.amount)}`}
        >
            <div className="flex flex-col gap-4">
                <dl className="grid gap-3 text-base">
                    <div className="grid gap-0.5">
                        <dt className="text-muted-foreground">Fechas</dt>
                        <dd>{dateSpan(request.startsOn, request.endsOn)}</dd>
                    </div>
                    <div className="grid gap-0.5">
                        <dt className="text-muted-foreground">Para qué es</dt>
                        <dd className="break-words whitespace-pre-line">
                            {request.reason}
                        </dd>
                    </div>
                    {request.project !== null && (
                        <div className="grid gap-0.5">
                            <dt className="text-muted-foreground">Proyecto</dt>
                            <dd>{request.project}</dd>
                        </div>
                    )}
                </dl>
                <ul
                    aria-label="Conceptos"
                    className="divide-y rounded-xl border"
                >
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
            </div>
        </BottomSheet>
    );
}
