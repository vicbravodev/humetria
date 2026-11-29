import ConfirmDialog from '@/components/humetria/confirm-dialog';
import type { DataRequestRow } from '@/types';

/** «Registrar respuesta»: the request is answered and the person gets the email; to a request for access, with the link to download their data. */
export default function PrivacyAnswerDialog({
    request,
    onClose,
}: {
    request: DataRequestRow;
    onClose: () => void;
}) {
    const to = request.email === null ? '' : ` a ${request.email}`;

    return (
        <ConfirmDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title="¿Registrar la respuesta?"
            description={
                request.type === 'access'
                    ? `Le mandamos por correo${to} un enlace para descargar una copia de sus datos (datos.json con sus postulaciones, respuestas, notas y evaluaciones, y sus archivos). Sirve una sola vez y por 7 días.`
                    : `Le escribimos por correo${to} para decirle que atendiste su solicitud.`
            }
            confirmLabel="Registrar respuesta"
            destructive={false}
            form={{ action: request.answerUrl, method: 'post' }}
        />
    );
}
