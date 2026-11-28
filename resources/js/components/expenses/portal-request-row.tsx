import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { expenseStatusTone } from '@/lib/expenses/status';
import { dateSpan } from '@/lib/leave/format';
import { show } from '@/routes/portal/expenses/requests';
import type { PortalExpenseRequest } from '@/types';

/** A request of the person: what and how much, for which days, where it stands; it opens the request. */
export default function PortalRequestRow({
    slug,
    request,
}: {
    slug: string;
    request: PortalExpenseRequest;
}) {
    return (
        <li>
            <Link
                href={show.url({ tenant: slug, request: request.id })}
                className="flex items-center gap-3 p-4"
            >
                <span className="flex min-w-0 flex-1 flex-col gap-1">
                    <span className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <span className="text-base font-semibold">
                            {request.kindLabel} de{' '}
                            <span className="tabular-nums">
                                {pesosWithCode(request.amount)}
                            </span>
                        </span>
                        <Badge
                            variant={expenseStatusTone(
                                request.status,
                                request.statusLabel,
                            )}
                        >
                            {request.statusLabel}
                        </Badge>
                    </span>
                    <span className="text-base text-muted-foreground">
                        {dateSpan(request.startsOn, request.endsOn)}
                    </span>
                </span>
                <ChevronRight
                    aria-hidden
                    className="size-5 shrink-0 text-muted-foreground"
                />
            </Link>
        </li>
    );
}
