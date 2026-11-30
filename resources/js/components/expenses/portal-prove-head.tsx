import PortalScreenHead from '@/components/expenses/portal-screen-head';
import { Badge } from '@/components/ui/badge';
import { pesosText } from '@/lib/expenses/pesos';
import { shortDate, shortSpan } from '@/lib/leave/format';
import type { PortalExpenseDetail } from '@/types';

/** The head of an advance being proven: by when, and how much was given while nothing was added; past its day, that it went by. */
export default function PortalProveHead({
    request,
    empty,
}: {
    request: PortalExpenseDetail;
    /** Nothing was added yet to prove it. */
    empty: boolean;
}) {
    const due =
        request.proofDueOn === null
            ? ''
            : ` · a más tardar el ${shortDate(request.proofDueOn)}`;

    if (request.overdue) {
        return (
            <>
                <PortalScreenHead
                    title="Su plazo venció"
                    subtitle={`${request.reason} · ${shortSpan(request.startsOn, request.endsOn)}`}
                />
                {request.proofDueOn !== null && (
                    <div>
                        <Badge variant="destructive">
                            Venció el {shortDate(request.proofDueOn)}
                        </Badge>
                    </div>
                )}
            </>
        );
    }

    return (
        <PortalScreenHead
            title="Compruebe su anticipo"
            subtitle={
                empty
                    ? `Se le entregaron ${pesosText(request.released ?? request.amount)}${due}`
                    : `${request.reason}${due}`
            }
        />
    );
}
