import { usePage } from '@inertiajs/react';
import PortalProofReasons from '@/components/expenses/portal-proof-reasons';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { missingReceiptText } from '@/lib/expenses/pending';
import { linesWithoutReceipt, reasonsAsked } from '@/lib/expenses/proof';
import { proof } from '@/routes/portal/expenses/requests';
import type { PortalExpenseLine } from '@/types';

/**
 * «Enviar comprobación», stuck to the foot (lienzo GV2Anticipo): off while something spent waits for its receipt, saying
 * which; with all of them, it asks why for what goes past the policy (P14) or, with nothing to ask, it sends what was added
 * to accounting after asking.
 */
export default function PortalSendProof({
    slug,
    requestId,
    lines,
}: {
    slug: string;
    requestId: string;
    lines: PortalExpenseLine[];
}) {
    const errors = usePage().props.errors;
    const missing = missingReceiptText(
        linesWithoutReceipt(lines).map((line) => line.category),
    );
    const asked = reasonsAsked(lines, errors);

    if (missing !== null) {
        return (
            <div className="grid gap-2">
                <p className="text-center text-meta text-muted-foreground">
                    {missing}
                </p>
                <Button disabled className="h-14 w-full text-lg font-semibold">
                    Enviar comprobación
                </Button>
            </div>
        );
    }

    if (asked.length > 0) {
        return (
            <PortalProofReasons
                slug={slug}
                requestId={requestId}
                lines={asked}
            />
        );
    }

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
