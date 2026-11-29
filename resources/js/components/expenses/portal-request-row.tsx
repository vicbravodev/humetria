import ReviewAmount from '@/components/expenses/review-amount';
import ListRow from '@/components/humetria/list-row';
import { Badge } from '@/components/ui/badge';
import { expenseStatusTone } from '@/lib/expenses/status';
import { shortSpan } from '@/lib/leave/format';
import { show } from '@/routes/portal/expenses/requests';
import type { PortalExpenseRequest } from '@/types';

/** A request of the person: what and what for, where it stands, for which days and how much; it opens the request. */
export default function PortalRequestRow({
    slug,
    request,
}: {
    slug: string;
    request: PortalExpenseRequest;
}) {
    return (
        <ListRow
            href={show.url({ tenant: slug, request: request.id })}
            title={`${request.kindLabel} · ${request.reason}`}
            badge={
                <Badge
                    variant={expenseStatusTone(
                        request.status,
                        request.statusLabel,
                    )}
                >
                    {request.statusLabel}
                </Badge>
            }
            meta={shortSpan(request.startsOn, request.endsOn)}
            value={<ReviewAmount amount={request.amount} />}
        />
    );
}
