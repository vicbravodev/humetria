import PrivacyRequestMenu from '@/components/recruitment/privacy-request-menu';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { deliveryNote, dueBadge } from '@/lib/recruitment/privacy';
import type { DataRequestRow, PrivacyAction } from '@/types';

/**
 * One request: who asked and what, when it arrived, its clock while it is owed (with why, once answered) or when it was
 * fulfilled, and what may be done with it.
 */
export default function PrivacyRequestRow({
    request,
    today,
    onAct,
}: {
    request: DataRequestRow;
    today: string;
    onAct: (action: PrivacyAction) => void;
}) {
    const due = dueBadge(request.dueOn, today);
    const note = deliveryNote(request);

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <span className="flex min-w-0 flex-col md:min-w-55">
                    <span className="font-medium">{request.who}</span>
                    {request.email !== null && (
                        <span className="text-sm text-muted-foreground">
                            {request.email}
                        </span>
                    )}
                </span>
            </TableCell>
            <TableCell className="whitespace-normal">
                <span className="flex max-w-[340px] flex-col gap-1">
                    <span>{request.kind}</span>
                    {request.details !== null && (
                        <span className="text-sm text-muted-foreground">
                            «{request.details}»
                        </span>
                    )}
                    {request.works && request.answeredOn === null && (
                        <span className="text-sm text-muted-foreground">
                            Trabaja en la empresa: sus datos no se cancelan
                            mientras trabaje. Responde con la razón.
                        </span>
                    )}
                </span>
            </TableCell>
            <TableCell className="text-muted-foreground tabular-nums">
                {request.receivedOn}
            </TableCell>
            <TableCell>
                {request.delivered ? (
                    <span className="text-muted-foreground tabular-nums">
                        Atendida el {request.answeredOn}
                    </span>
                ) : (
                    <span className="flex flex-col items-start gap-1">
                        <Badge variant={due.variant}>{due.label}</Badge>
                        {note !== null && (
                            <span className="text-sm text-muted-foreground">
                                {note}
                            </span>
                        )}
                    </span>
                )}
            </TableCell>
            <TableCell className="text-right">
                <PrivacyRequestMenu request={request} onAct={onAct} />
            </TableCell>
        </TableRow>
    );
}
