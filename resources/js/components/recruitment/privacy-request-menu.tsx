import { router } from '@inertiajs/react';
import {
    Check,
    Download,
    HandHelping,
    PencilLine,
    Send,
    Trash2,
} from 'lucide-react';
import RowMenu from '@/components/humetria/row-menu';
import type { DataRequestRow, PrivacyAction } from '@/types';

/** What may be done with a request: what its kind takes while it is open, the answer and its delivery, a copy of the data. */
export default function PrivacyRequestMenu({
    request,
    onAct,
}: {
    request: DataRequestRow;
    onAct: (action: PrivacyAction) => void;
}) {
    const open = request.answeredOn === null;
    const items = [
        ...(request.rectifyUrl !== null
            ? [
                  {
                      label: 'Corregir datos',
                      icon: PencilLine,
                      onSelect: () => onAct('rectify'),
                  },
              ]
            : []),
        ...(open
            ? [
                  {
                      label: 'Registrar respuesta',
                      icon: Check,
                      onSelect: () => onAct('answer'),
                  },
              ]
            : []),
        ...(request.deliverUrl !== null
            ? [
                  {
                      label: 'Registrar entrega por otro medio',
                      icon: HandHelping,
                      onSelect: () => onAct('deliver'),
                  },
              ]
            : []),
        ...(request.resendUrl !== null && !request.noEmail
            ? [
                  {
                      label: 'Reenviar respuesta',
                      icon: Send,
                      onSelect: () =>
                          request.resendUrl !== null &&
                          router.post(
                              request.resendUrl,
                              {},
                              { preserveScroll: true },
                          ),
                  },
              ]
            : []),
        {
            label: 'Exportar sus datos',
            icon: Download,
            onSelect: () => window.location.assign(request.exportUrl),
        },
        ...(request.cancelUrl !== null
            ? [
                  {
                      label: 'Cancelar sus datos',
                      icon: Trash2,
                      onSelect: () => onAct('cancel'),
                      destructive: true,
                  },
              ]
            : []),
    ];

    return (
        <RowMenu
            label={`Acciones de la solicitud de ${request.email ?? request.who}`}
            items={items}
        />
    );
}
