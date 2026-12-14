import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { cancelNote } from '@/lib/expenses/portal';
import { cancel } from '@/routes/portal/expenses/requests';
import type { PortalExpenseDetail } from '@/types';

/**
 * The person cancels their request: while it waits, or once a receipt was rejected. What was given and not proven is
 * returned; the expenses of a reimbursement do not go back to «Por enviar» (P3).
 */
export default function PortalCancel({
    slug,
    request,
    given,
}: {
    slug: string;
    request: Pick<PortalExpenseDetail, 'id' | 'kind'>;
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
            description={cancelNote(request.kind, given)}
            confirmLabel="Sí, cancelar"
            dismissLabel="Volver"
            form={cancel.form({ tenant: slug, request: request.id })}
            preserveScroll
        />
    );
}
