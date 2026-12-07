import { Badge } from '@/components/ui/badge';
import { approvalBadge } from '@/lib/attendance/overtime-approval';
import type { OvertimeApproval } from '@/lib/attendance/overtime-approval';

/** «Extra por autorizar», «Extra autorizado» or «Extra no autorizado»; nothing on a day without it. */
export default function OvertimeApprovalBadge({
    approval,
    className,
}: {
    approval: OvertimeApproval | null;
    className?: string;
}) {
    if (approval === null) {
        return null;
    }

    const badge = approvalBadge(approval.status);

    return (
        <Badge variant={badge.variant} className={className}>
            {badge.label}
        </Badge>
    );
}
