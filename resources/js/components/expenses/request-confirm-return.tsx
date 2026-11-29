import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { returned } from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail } from '@/types';

/** Accounting confirms that the person returned what was left over of their advance: it is settled. */
export default function RequestConfirmReturn({
    request,
}: {
    request: ExpenseRequestDetail;
}) {
    const tenantSlug = useTenantSlug();
    const owed = pesosWithCode(request.owed ?? '0');

    return (
        <ConfirmDialog
            trigger={
                <Button className="max-sm:h-11 max-sm:w-full">
                    Confirmar devolución
                </Button>
            }
            title={`¿${request.name} devolvió ${owed}?`}
            description="Registra la devolución y liquida el anticipo. La plataforma no mueve dinero."
            confirmLabel="Sí, confirmar"
            dismissLabel="Volver"
            destructive={false}
            form={returned.form({
                tenant: tenantSlug,
                expenseRequest: request.id,
            })}
            preserveScroll
        />
    );
}
