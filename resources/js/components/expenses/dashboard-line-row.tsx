import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { lineStatusLabel } from '@/lib/expenses/dashboard';
import StackedMxn from '@/components/humetria/stacked-mxn';
import { pesosText } from '@/lib/expenses/pesos';
import { satLabel, satWarns } from '@/lib/expenses/sat';
import { shortDate } from '@/lib/leave/format';
import { show } from '@/routes/tenant/expenses/requests';
import type { ExpenseDashboardLine } from '@/types';

const TONE = {
    pending: 'secondary',
    accepted: 'success',
    rejected: 'destructive',
} as const;

/** A line spent in the period: when, who, what for and how much, where it stands and what to look at twice; it opens its request. */
export default function DashboardLineRow({
    line,
}: {
    line: ExpenseDashboardLine;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <TableRow>
            <TableCell className="text-muted-foreground">
                {shortDate(line.spentOn)}
            </TableCell>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                <Link
                    href={show.url({
                        tenant: tenantSlug,
                        expenseRequest: line.requestId,
                    })}
                    className="touch-hit text-primary hover:underline"
                >
                    {line.name}
                </Link>
            </TableCell>
            <TableCell className="whitespace-normal">
                {line.category}
                {line.project !== null && (
                    <span className="block text-meta text-muted-foreground">
                        {line.project}
                    </span>
                )}
            </TableCell>
            <TableCell className="whitespace-normal">
                <span className="flex flex-wrap gap-1.5">
                    <Badge variant={TONE[line.status]}>
                        {lineStatusLabel(line.status)}
                    </Badge>
                    {line.exceedsPolicy && (
                        <Badge variant="warning">Excede la política</Badge>
                    )}
                    {!line.deductible && (
                        <Badge variant="outline">No deducible</Badge>
                    )}
                    {line.sat !== null && satWarns(line.sat) && (
                        <Badge variant="destructive">
                            {satLabel(line.sat)}
                        </Badge>
                    )}
                </span>
            </TableCell>
            <TableCell className="pr-6 text-right tabular-nums">
                {pesosText(line.amount)}
                <StackedMxn />
            </TableCell>
        </TableRow>
    );
}
