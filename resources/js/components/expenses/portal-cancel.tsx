import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { cancel } from '@/routes/portal/expenses/requests';

/** The person cancels their request: while it waits, or once a receipt was rejected. What was given and not proven is returned. */
export default function PortalCancel({
    slug,
    requestId,
    given,
}: {
    slug: string;
    requestId: string;
    /** Whether the money of an advance was given: what was not proven is to be returned. */
    given: boolean;
}) {
    return (
        <ConfirmDialog
            trigger={
                <Button
                    variant="ghost"
                    className="h-12 w-full text-destructive hover:text-destructive"
                >
                    Cancelar solicitud
                </Button>
            }
            title="¿Cancelar su solicitud?"
            description={
                given
                    ? 'Lo que no comprobó del anticipo tendrá que devolverlo.'
                    : 'Ya no seguirá su camino. Puede pedir otra cuando la necesite.'
            }
            confirmLabel="Sí, cancelar"
            dismissLabel="Volver"
            form={cancel.form({ tenant: slug, request: requestId })}
            preserveScroll
        />
    );
}
