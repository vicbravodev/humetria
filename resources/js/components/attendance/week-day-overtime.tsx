import { Badge } from '@/components/ui/badge';
import { approvalBadge } from '@/lib/attendance/overtime-approval';
import type { OvertimeApproval } from '@/lib/attendance/overtime-approval';

/** Where the authorization of the day's overtime stands and RH's reason (board MiSemana); nothing on a day without it. */
export default function WeekDayOvertime({
    approval,
}: {
    approval: OvertimeApproval | undefined;
}) {
    if (approval === undefined) {
        return null;
    }

    const badge = approvalBadge(approval.status);

    return (
        <div className="flex flex-col items-start gap-1 pb-1 pl-6">
            <Badge variant={badge.variant}>{badge.label}</Badge>
            {approval.reason !== null && (
                <p className="text-base text-pretty text-muted-foreground">
                    Motivo: {approval.reason}
                </p>
            )}
        </div>
    );
}
