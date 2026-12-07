import OvertimeApprovalBadge from '@/components/attendance/overtime-approval-badge';
import type { OvertimeApproval } from '@/lib/attendance/overtime-approval';

/** Where the authorization of the day's overtime stands and RH's reason (board MiSemana); nothing on a day without it. */
export default function WeekDayOvertime({
    approval,
}: {
    approval: OvertimeApproval | null;
}) {
    return (
        approval !== null && (
            <div className="flex flex-col items-start gap-1 pb-1 pl-6">
                <OvertimeApprovalBadge approval={approval} />
                {approval.reason !== null && (
                    <p className="text-base text-pretty text-muted-foreground">
                        Motivo: {approval.reason}
                    </p>
                )}
            </div>
        )
    );
}
