import { Link } from '@inertiajs/react';
import RequestCase from '@/components/expenses/request-case';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { show } from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail, PortalExpenseLine } from '@/types';

/**
 * How a request was settled: the reimbursement of what an advance did not cover links back to its advance, and an advance
 * tells its case (RequestCase: it ran out, something was left over, or its day went by).
 */
export default function RequestSettlement({
    request,
    lines,
}: {
    request: ExpenseRequestDetail;
    lines: PortalExpenseLine[];
}) {
    const tenantSlug = useTenantSlug();

    return request.parentId === null ? (
        <RequestCase request={request} lines={lines} />
    ) : (
        <Notice
            action={
                <Button asChild variant="outline" size="sm">
                    <Link
                        href={show.url({
                            tenant: tenantSlug,
                            expenseRequest: request.parentId,
                        })}
                    >
                        Ver el anticipo
                    </Link>
                </Button>
            }
        >
            <strong>Es el faltante de un anticipo.</strong> Contabilidad ya
            aceptó sus comprobantes.
        </Notice>
    );
}
