import { useState } from 'react';
import PortalProofDialog from '@/components/expenses/portal-proof-dialog';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { proof } from '@/routes/portal/expenses/requests';
import type { ExpenseOption } from '@/types';

/**
 * Proving an advance whose money was given: add what was spent, one at a time with its receipt, and send it all to
 * accounting once it is there.
 */
export default function PortalProofActions({
    slug,
    requestId,
    today,
    categories,
    canSubmit,
}: {
    slug: string;
    requestId: string;
    today: string;
    categories: ExpenseOption[];
    canSubmit: boolean;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <section
            aria-labelledby="expense-proving"
            className="grid gap-3 card p-4"
        >
            <h2 id="expense-proving" className="text-xl font-semibold">
                Compruebe su anticipo
            </h2>
            <p className="text-base">
                Agregue cada gasto con su factura o su ticket. Cuando estén
                todos, envíe la comprobación a contabilidad.
            </p>
            <div className="flex flex-col gap-2 sm:flex-row">
                <Button
                    type="button"
                    size="lg"
                    variant={canSubmit ? 'outline' : 'default'}
                    onClick={() => setAdding(true)}
                >
                    Agregar gasto
                </Button>
                {canSubmit && (
                    <ConfirmDialog
                        trigger={<Button size="lg">Enviar comprobación</Button>}
                        title="¿Enviar la comprobación a contabilidad?"
                        description="Revisará cada comprobante. Ya no podrá agregar gastos."
                        confirmLabel="Sí, enviar"
                        dismissLabel="Volver"
                        destructive={false}
                        form={proof.form({ tenant: slug, request: requestId })}
                        preserveScroll
                    />
                )}
            </div>
            <PortalProofDialog
                slug={slug}
                requestId={requestId}
                today={today}
                categories={categories}
                open={adding}
                onOpenChange={setAdding}
            />
        </section>
    );
}
