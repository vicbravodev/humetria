import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { remove } from '@/routes/portal/expenses/lines';
import type { PortalExpenseLine } from '@/types';

/** Taking out an expense added to an advance being proven, with its receipt, after asking. */
export default function PortalLineFix({
    slug,
    requestId,
    line,
}: {
    slug: string;
    requestId: string;
    line: PortalExpenseLine;
}) {
    return (
        <div className="pt-2">
            <ConfirmDialog
                trigger={
                    <Button variant="outline" className="h-12 w-full">
                        Quitar este gasto
                    </Button>
                }
                title={`¿Quitar ${line.category} por ${pesosWithCode(line.amount)}?`}
                description="Se borra con su comprobante. No cuenta como comprobado."
                confirmLabel="Sí, quitar"
                dismissLabel="Volver"
                form={remove.form({
                    tenant: slug,
                    request: requestId,
                    line: line.id,
                })}
                preserveScroll
            />
        </div>
    );
}
