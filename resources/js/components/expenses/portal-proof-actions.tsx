import { useState } from 'react';
import PortalProofDialog from '@/components/expenses/portal-proof-dialog';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { shortDate } from '@/lib/leave/format';
import { nothing, proof } from '@/routes/portal/expenses/requests';
import type { ExpenseOption } from '@/types';

/**
 * Proving an advance whose money was given: add what was spent, one at a time with its receipt, and send it all to
 * accounting once it is there; or, before adding anything, say nothing of it was spent («No gasté nada»). Past its day,
 * it says so and what to do instead.
 */
export default function PortalProofActions({
    slug,
    requestId,
    today,
    categories,
    canSubmit,
    overdueSince,
}: {
    slug: string;
    requestId: string;
    today: string;
    categories: ExpenseOption[];
    canSubmit: boolean;
    /** The day its term ended, when it went past it unresolved: it says so and what to do, not «Compruebe». */
    overdueSince: string | null;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <section
            aria-labelledby="expense-proving"
            className="grid gap-3 card p-4"
        >
            <h2 id="expense-proving" className="text-xl font-semibold">
                {overdueSince === null
                    ? 'Compruebe su anticipo'
                    : 'Su anticipo venció sin comprobar'}
            </h2>
            <p className="text-base">
                {overdueSince === null
                    ? 'Agregue cada gasto con su factura o su ticket. Cuando estén todos, envíe la comprobación a contabilidad.'
                    : `El plazo para comprobarlo venció el ${shortDate(overdueSince)}. Agregue sus gastos y envíe la comprobación cuanto antes, o hable con contabilidad para resolverlo.`}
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
                {canSubmit ? (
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
                ) : (
                    <ConfirmDialog
                        trigger={
                            <Button size="lg" variant="outline">
                                No gasté nada
                            </Button>
                        }
                        title="¿No gastó nada de su anticipo?"
                        description="Tendrá que devolverlo completo y ya no podrá agregar gastos. Contabilidad confirmará cuando lo devuelva."
                        confirmLabel="Sí, no gasté nada"
                        dismissLabel="Volver"
                        destructive={false}
                        form={nothing.form({
                            tenant: slug,
                            request: requestId,
                        })}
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
