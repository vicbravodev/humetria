import { Form } from '@inertiajs/react';
import ReviewAccept from '@/components/expenses/review-accept';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { pesosText } from '@/lib/expenses/pesos';
import { reject } from '@/routes/tenant/expenses/lines';
import type { ReviewExpenseLine } from '@/types';

/**
 * What accounting answers of the receipt open (lienzo Revisión): the reason if it rejects it, which the person reads, then
 * Rechazar, «Aceptar $tope» where it applies and Aceptar.
 */
export default function ReviewActions({
    target,
    line,
}: {
    target: { tenant: string; expenseRequest: string; line: string };
    line: ReviewExpenseLine;
}) {
    const id = `review-reason-${line.id}`;
    const formId = `review-reject-${line.id}`;

    return (
        <div className="flex flex-col gap-2 border-t pt-4">
            <Form
                id={formId}
                {...reject.form(target)}
                options={{ preserveScroll: true, preserveState: true }}
                resetOnSuccess
                className="flex flex-col gap-2"
            >
                {({ errors }) => (
                    <>
                        <Label htmlFor={id} className="text-meta">
                            Motivo si lo rechazas
                        </Label>
                        <Textarea
                            id={id}
                            name="reason"
                            rows={2}
                            maxLength={500}
                            placeholder={
                                line.cap === null
                                    ? 'Ej. La factura es de otra fecha.'
                                    : `Ej. Solo se reconocen ${pesosText(line.cap)}; el resto lo cubre la persona.`
                            }
                            aria-invalid={
                                errors['reason'] === undefined
                                    ? undefined
                                    : true
                            }
                        />
                        <InputError message={errors['reason']} />
                    </>
                )}
            </Form>
            <div className="flex flex-wrap justify-end gap-2">
                <Button
                    type="submit"
                    form={formId}
                    variant="outline"
                    className="max-sm:h-11"
                >
                    Rechazar
                </Button>
                <ReviewAccept target={target} line={line} />
            </div>
        </div>
    );
}
