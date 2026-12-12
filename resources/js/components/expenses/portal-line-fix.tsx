import { Camera } from 'lucide-react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import FileDropZone from '@/components/humetria/file-drop-zone';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { remove } from '@/routes/portal/expenses/lines';
import type { PortalExpenseLine } from '@/types';

/**
 * What can be done with an expense added to an advance being proven: its receipt, when it still waits for one (the camera
 * opens at once, or the invoice from the files, in the sheet of the advance), and taking it out with its receipt, after
 * asking.
 */
export default function PortalLineFix({
    slug,
    requestId,
    line,
    onReceipt,
}: {
    slug: string;
    requestId: string;
    line: PortalExpenseLine;
    onReceipt: (file: File | null) => void;
}) {
    return (
        <div className="grid gap-2 pt-2">
            {line.receipts.length === 0 && (
                <>
                    <FileDropZone
                        id={`expense-line-photo-${line.id}`}
                        accept="image/*"
                        capture
                        look="button"
                        icon={Camera}
                        title="Tomar foto del comprobante"
                        onFiles={([file]) => {
                            if (file !== undefined) {
                                onReceipt(file);
                            }
                        }}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        className="h-12 w-full"
                        onClick={() => onReceipt(null)}
                    >
                        Subir factura u otro archivo
                    </Button>
                </>
            )}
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
    );
}
