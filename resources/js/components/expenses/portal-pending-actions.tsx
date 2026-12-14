import { Camera } from 'lucide-react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import FileDropZone from '@/components/humetria/file-drop-zone';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { remove } from '@/routes/portal/expenses/pending';
import type { PortalPendingExpense } from '@/types';

/** What the sheet of the expense shows: what is known of it, correcting it, or moving it to an advance. */
export type PendingMode = 'facts' | 'edit' | 'move';

/** The ways out of an expense of «Por enviar»: its receipt, correcting it, moving it to an advance, or taking it out. */
export default function PortalPendingActions({
    slug,
    expense,
    movable,
    onMode,
    onReceipt,
}: {
    slug: string;
    expense: PortalPendingExpense;
    movable: boolean;
    onMode: (mode: PendingMode) => void;
    onReceipt: (file: File | null) => void;
}) {
    const missing = expense.receipt === null;

    return (
        <div className="grid gap-2">
            <FileDropZone
                id={`expense-pending-photo-${expense.id}`}
                accept="image/*"
                capture
                look="button"
                icon={Camera}
                title={
                    missing ? 'Tomar foto del comprobante' : 'Tomar otra foto'
                }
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
                {missing
                    ? 'Subir factura u otro archivo'
                    : 'Cambiar comprobante'}
            </Button>
            <Button
                type="button"
                variant="outline"
                className="h-12 w-full"
                onClick={() => onMode('edit')}
            >
                Corregir datos
            </Button>
            {movable && (
                <Button
                    type="button"
                    variant="outline"
                    className="h-12 w-full"
                    onClick={() => onMode('move')}
                >
                    Pasar al anticipo
                </Button>
            )}
            <ConfirmDialog
                trigger={
                    <Button variant="ghost" className="h-12 w-full">
                        Quitar este gasto
                    </Button>
                }
                title={`¿Quitar ${expense.category} por ${pesosWithCode(expense.amount)}?`}
                description="Se borra con su comprobante y deja de estar en «Por enviar»."
                confirmLabel="Sí, quitar"
                dismissLabel="Volver"
                form={remove.form({ tenant: slug, pending: expense.id })}
                preserveScroll
            />
        </div>
    );
}
