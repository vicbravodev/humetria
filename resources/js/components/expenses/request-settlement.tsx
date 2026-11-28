import { Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { show } from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail } from '@/types';

/**
 * How an advance and its shortfall are tied: a settled advance links the reimbursement of what it did not cover, and that
 * reimbursement links back to its advance.
 */
export default function RequestSettlement({
    request,
}: {
    request: ExpenseRequestDetail;
}) {
    const tenantSlug = useTenantSlug();
    const link = (id: string, label: string) => (
        <Button asChild variant="outline" size="sm">
            <Link href={show.url({ tenant: tenantSlug, expenseRequest: id })}>
                {label}
            </Link>
        </Button>
    );

    if (request.shortfall !== null) {
        return (
            <Notice action={link(request.shortfall.id, 'Ver el reembolso')}>
                <strong>
                    Faltaron {pesosWithCode(request.shortfall.amount)}.
                </strong>{' '}
                Se pidieron como un reembolso que pasa por sus jefes.
            </Notice>
        );
    }

    return request.parentId === null ? null : (
        <Notice action={link(request.parentId, 'Ver el anticipo')}>
            <strong>Es el faltante de un anticipo.</strong> Contabilidad ya
            aceptó sus comprobantes.
        </Notice>
    );
}
