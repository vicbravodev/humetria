import { useState } from 'react';
import PortalReceiptDialog from '@/components/expenses/portal-receipt-dialog';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { remove } from '@/routes/portal/expenses/lines';
import type { PortalExpenseLine } from '@/types';

/**
 * What the person does with a line of what was spent: replace the receipt accounting rejected, or take the line out; while
 * the advance is being proven, take it out.
 */
export default function PortalLineFix({
    slug,
    requestId,
    line,
    replaceable,
}: {
    slug: string;
    requestId: string;
    line: PortalExpenseLine;
    /** Whether accounting rejected it: its receipt can be replaced. */
    replaceable: boolean;
}) {
    const [replacing, setReplacing] = useState(false);

    return (
        <div className="flex flex-col gap-2 pt-2 sm:flex-row">
            {replaceable && (
                <Button
                    type="button"
                    onClick={() => setReplacing(true)}
                    className="max-sm:h-11"
                >
                    Reemplazar comprobante
                </Button>
            )}
            <ConfirmDialog
                trigger={
                    <Button variant="outline" className="max-sm:h-11">
                        Quitar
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
            {replaceable && (
                <PortalReceiptDialog
                    slug={slug}
                    requestId={requestId}
                    line={line}
                    open={replacing}
                    onOpenChange={setReplacing}
                />
            )}
        </div>
    );
}
