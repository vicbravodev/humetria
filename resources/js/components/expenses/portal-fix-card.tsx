import { Camera } from 'lucide-react';
import ReviewAmount from '@/components/expenses/review-amount';
import FileDropZone from '@/components/humetria/file-drop-zone';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { remove } from '@/routes/portal/expenses/lines';
import type { PortalExpenseLine } from '@/types';

/**
 * A receipt accounting rejected (lienzo PortalRechazo): what it was and how much, what accounting said, in its words, and
 * the two ways out: another photo (the camera opens at once) or taking it out.
 */
export default function PortalFixCard({
    slug,
    requestId,
    line,
    onPhoto,
    onInvoice,
}: {
    slug: string;
    requestId: string;
    line: PortalExpenseLine;
    onPhoto: (file: File) => void;
    onInvoice: () => void;
}) {
    return (
        <li className="overflow-hidden card border-destructive">
            <div className="flex flex-col gap-2.5 p-4">
                <span className="flex items-start justify-between gap-3">
                    <span className="min-w-0 font-semibold break-words">
                        {line.category}
                        {line.description !== null && ` · ${line.description}`}
                    </span>
                    <ReviewAmount amount={line.amount} />
                </span>
                <div>
                    <Badge variant="destructive">Rechazado</Badge>
                </div>
                {line.rejectionReason !== null && (
                    <p className="flex flex-col gap-1 rounded-[10px] bg-muted p-3 text-base">
                        <span className="text-meta text-muted-foreground">
                            Contabilidad dice:
                        </span>
                        <span className="break-words">
                            «{line.rejectionReason}»
                        </span>
                    </p>
                )}
            </div>
            <div className="flex flex-col gap-2 border-t p-4">
                <FileDropZone
                    id={`expense-retake-${line.id}`}
                    accept="image/*"
                    capture
                    look="button"
                    icon={Camera}
                    title="Tomar otra foto"
                    onFiles={([file]) => {
                        if (file !== undefined) {
                            onPhoto(file);
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    className="h-12 w-full"
                    onClick={onInvoice}
                >
                    Subir factura u otro archivo
                </Button>
                <ConfirmDialog
                    trigger={
                        <Button variant="ghost" className="h-12 w-full">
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
        </li>
    );
}
