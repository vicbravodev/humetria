import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { paid } from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail } from '@/types';

/**
 * Accounting records that an approved reimbursement was paid: what was accepted of it, never what it asked for. The
 * platform moves no money.
 */
export default function RequestPay({
    request,
}: {
    request: ExpenseRequestDetail;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <ConfirmDialog
            trigger={
                <Button className="max-sm:h-11 max-sm:w-full">
                    Marcar como pagado
                </Button>
            }
            title={`¿Marcar como pagados ${pesosWithCode(request.toPay ?? request.amount)} a ${request.name}?`}
            description="Registra que se le pagó el reembolso. La plataforma no mueve dinero."
            confirmLabel="Sí, marcar pagado"
            dismissLabel="Volver"
            destructive={false}
            form={paid.form({ tenant: tenantSlug, expenseRequest: request.id })}
            preserveScroll
        />
    );
}
