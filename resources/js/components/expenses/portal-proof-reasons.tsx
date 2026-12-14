import { Form } from '@inertiajs/react';
import { useState } from 'react';
import PortalOverrunField from '@/components/expenses/portal-overrun-field';
import BottomSheet from '@/components/humetria/bottom-sheet';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { proof } from '@/routes/portal/expenses/requests';
import type { PortalExpenseLine } from '@/types';

/**
 * «Enviar comprobación» when something spent goes past the policy and nobody said why (P14): a sheet asks why for each,
 * in its own words, and sends the proof with them (`overrun_reasons[id]`). The server says what is still missing, by expense.
 */
export default function PortalProofReasons({
    slug,
    requestId,
    lines,
}: {
    slug: string;
    requestId: string;
    lines: PortalExpenseLine[];
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                className="h-14 w-full text-lg font-semibold"
                onClick={() => setOpen(true)}
            >
                Enviar comprobación
            </Button>
            <BottomSheet
                open={open}
                onOpenChange={setOpen}
                title="Enviar comprobación"
                description="Antes de enviarla, diga por qué estos gastos pasan su política. Contabilidad revisará cada comprobante y ya no podrá agregar gastos."
            >
                <Form
                    {...proof.form({ tenant: slug, request: requestId })}
                    noValidate
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="flex flex-col"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid content-start gap-5 pb-5">
                                {lines.map((line) => (
                                    <PortalOverrunField
                                        key={line.id}
                                        field={{
                                            id: `expense-proof-${line.id}-overrun`,
                                            name: `overrun_reasons[${line.id}]`,
                                        }}
                                        hint={`${line.category} por ${pesosWithCode(line.amount)} pasa lo que permite su política.`}
                                        error={
                                            errors[
                                                `lines.${line.id}.overrun_reason`
                                            ]
                                        }
                                    />
                                ))}
                                <InputError
                                    message={
                                        errors['request'] ?? errors['lines']
                                    }
                                />
                            </div>
                            <div className="sticky bottom-0 -mx-4 border-t bg-popover px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
                                <Button
                                    type="submit"
                                    loading={processing}
                                    className="h-14 w-full text-lg font-semibold"
                                >
                                    Enviar comprobación
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </BottomSheet>
        </>
    );
}
