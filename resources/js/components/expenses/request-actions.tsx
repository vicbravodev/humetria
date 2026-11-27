import { useState } from 'react';
import RequestRejectForm from '@/components/expenses/request-reject-form';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosText } from '@/lib/expenses/pesos';
import { release } from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail } from '@/types';

/** Accounting's two answers to an advance its managers approved: release all its money, or reject it with a reason. */
export default function RequestActions({
    request,
}: {
    request: ExpenseRequestDetail;
}) {
    const tenantSlug = useTenantSlug();
    const [rejecting, setRejecting] = useState(false);

    return (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => setRejecting(true)}
                className="max-sm:h-11 max-sm:w-full"
            >
                Rechazar
            </Button>
            <ConfirmDialog
                trigger={
                    <Button className="max-sm:h-11 max-sm:w-full">
                        Liberar anticipo
                    </Button>
                }
                title={`¿Liberar ${pesosText(request.amount)} a ${request.name}?`}
                description="Registra que se le entregó el dinero; tendrá que comprobarlo. La plataforma no mueve dinero."
                confirmLabel="Sí, liberar"
                dismissLabel="Volver"
                destructive={false}
                form={release.form({
                    tenant: tenantSlug,
                    expenseRequest: request.id,
                })}
                preserveScroll
            />
            <RequestRejectForm
                requestId={request.id}
                name={request.name}
                open={rejecting}
                onOpenChange={setRejecting}
            />
        </>
    );
}
