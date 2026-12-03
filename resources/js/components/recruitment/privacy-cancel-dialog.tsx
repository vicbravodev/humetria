import ConfirmDialog from '@/components/humetria/confirm-dialog';
import type { DataRequestRow } from '@/types';

/**
 * «Cancelar sus datos» of an erasure or an opposition (C-09, LFPDPPP art. 24): the person is answered, what was in process
 * is withdrawn and they are blocked today until the retention erases them.
 */
export default function PrivacyCancelDialog({
    request,
    blockDays,
    onClose,
}: {
    request: DataRequestRow;
    blockDays: number;
    onClose: () => void;
}) {
    const to = request.email === null ? '' : ` a ${request.email}`;

    return (
        <ConfirmDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={`¿Cancelar los datos de ${request.who}?`}
            description={`Le escribimos${to} que atendiste su solicitud. Su ficha queda bloqueada desde hoy: ya no aparece en listas ni búsquedas y su enlace deja de abrir. En ${blockDays} días se borra con sus postulaciones, evaluaciones y archivos. No se puede deshacer.`}
            confirmLabel="Cancelar sus datos"
            dismissLabel="Volver"
            form={{ action: request.cancelUrl ?? '', method: 'post' }}
        >
            <p className="text-sm">
                Sus postulaciones que seguían en proceso quedan como retiradas.
            </p>
        </ConfirmDialog>
    );
}
