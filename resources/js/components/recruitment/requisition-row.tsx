import Initials from '@/components/humetria/initials';
import RequisitionDecision from '@/components/recruitment/requisition-decision';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { shortDate } from '@/lib/calendar-date';
import {
    rangeText,
    reasonText,
    waitText,
} from '@/lib/recruitment/requisitions';
import type { RequisitionRow as Row } from '@/types';

/** One requisition of the queue: the job and where, who asked, why, its range, how long it waited and its answer. */
export default function RequisitionRow({
    requisition,
    remindAfterDays,
    canDecide,
    canManage,
}: {
    requisition: Row;
    remindAfterDays: number;
    canDecide: boolean;
    canManage: boolean;
}) {
    const waiting = requisition.status === 'pending';
    const late = waiting && requisition.daysWaiting >= remindAfterDays;
    const wait = waitText(requisition.daysWaiting);

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <span className="flex min-w-0 flex-col md:min-w-56">
                    <span className="font-medium">{requisition.title}</span>
                    <span className="text-sm text-muted-foreground">
                        {requisition.where}
                    </span>
                </span>
            </TableCell>
            <TableCell>
                <span className="flex items-center gap-2.5 whitespace-nowrap">
                    <Initials name={requisition.requester} />
                    {requisition.requester}
                </span>
            </TableCell>
            <TableCell className="whitespace-normal">
                {reasonText(requisition)}
            </TableCell>
            <TableCell className="tabular-nums">
                {rangeText(requisition.salary)}
            </TableCell>
            <TableCell>
                {late ? (
                    <Badge variant="warning">{wait}</Badge>
                ) : (
                    <span className="tabular-nums">
                        {waiting ? wait : shortDate(requisition.requestedOn)}
                    </span>
                )}
            </TableCell>
            <TableCell className="text-right max-md:w-full">
                <RequisitionDecision
                    requisition={requisition}
                    canDecide={canDecide}
                    canManage={canManage}
                />
            </TableCell>
        </TableRow>
    );
}
