import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { proof } from '@/routes/portal/expenses/requests';

/** «Enviar comprobación», stuck to the foot: it sends what was added to accounting, after asking. */
export default function PortalSendProof({
    slug,
    requestId,
}: {
    slug: string;
    requestId: string;
}) {
    return (
        <ConfirmDialog
            trigger={
                <Button className="h-14 w-full text-lg font-semibold">
                    Enviar comprobación
                </Button>
            }
            title="¿Enviar la comprobación a contabilidad?"
            description="Revisará cada comprobante. Ya no podrá agregar gastos."
            confirmLabel="Sí, enviar"
            dismissLabel="Volver"
            destructive={false}
            form={proof.form({ tenant: slug, request: requestId })}
            preserveScroll
        />
    );
}
