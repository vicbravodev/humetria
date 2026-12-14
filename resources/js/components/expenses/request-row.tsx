import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import StackedMxn from '@/components/humetria/stacked-mxn';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosText } from '@/lib/expenses/pesos';
import { expenseStatusTone } from '@/lib/expenses/status';
import { shortDate, shortSpan } from '@/lib/leave/format';
import { show } from '@/routes/tenant/expenses/requests';
import type { ExpenseQueueRow } from '@/types';

/**
 * A request in the panel's list: who, what and how much (of a reimbursement to be paid, what is paid of it), its days and
 * where it stands; it opens the request.
 */
export default function RequestRow({ request }: { request: ExpenseQueueRow }) {
    const tenantSlug = useTenantSlug();

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                <Link
                    href={show.url({
                        tenant: tenantSlug,
                        expenseRequest: request.id,
                    })}
                    className="touch-hit text-primary hover:underline"
                >
                    {request.name}
                </Link>
            </TableCell>
            <TableCell className="whitespace-normal">
                {request.kindLabel}
            </TableCell>
            <TableCell className="text-muted-foreground">
                {shortSpan(request.startsOn, request.endsOn)}
            </TableCell>
            <TableCell className="text-muted-foreground">
                {request.proofDueOn === null
                    ? `Pedida el ${shortDate(request.askedOn)}`
                    : `Comprobar al ${shortDate(request.proofDueOn)}`}
            </TableCell>
            <TableCell>
                <Badge
                    variant={expenseStatusTone(
                        request.status,
                        request.statusLabel,
                    )}
                >
                    {request.statusLabel}
                </Badge>
            </TableCell>
            <TableCell className="pr-6 text-right tabular-nums">
                {pesosText(request.toPay ?? request.amount)}
                <StackedMxn />
            </TableCell>
        </TableRow>
    );
}
