import { Form } from '@inertiajs/react';
import { useState } from 'react';
import PortalOverrunField from '@/components/expenses/portal-overrun-field';
import PortalPaidWithField from '@/components/expenses/portal-paid-with-field';
import InputError from '@/components/humetria/input-error';
import SegmentedControl from '@/components/humetria/segmented-control';
import { Button } from '@/components/ui/button';
import { pesosText } from '@/lib/expenses/pesos';
import { move } from '@/routes/portal/expenses/pending';
import type {
    ExpensePaidWith,
    PortalOpenAdvance,
    PortalPendingExpense,
} from '@/types';

/**
 * «Pasar al anticipo»: an expense kept to ask for later goes to an advance of the person whose money was given, the first
 * (the nearest day to prove) unless they pick another, saying how it was paid (C-27). With its receipt and past the policy,
 * why may be said now, never must: the one missing is asked when the proof is sent (P14).
 */
export default function PortalPendingMove({
    slug,
    expense,
    advances,
    onDone,
}: {
    slug: string;
    expense: PortalPendingExpense;
    advances: PortalOpenAdvance[];
    onDone: () => void;
}) {
    const [advanceId, setAdvanceId] = useState(advances[0]?.id ?? '');
    const [paidWith, setPaidWith] = useState<ExpensePaidWith>('own');
    const asked =
        expense.receipt !== null &&
        expense.exceedsPolicy &&
        expense.overrunReason === null;

    return (
        <Form
            {...move.form({ tenant: slug, pending: expense.id })}
            noValidate
            options={{ preserveScroll: true }}
            className="grid gap-5 pt-2"
        >
            {({ processing, errors }) => (
                <>
                    <SegmentedControl
                        name="request_id"
                        label="¿A qué anticipo?"
                        options={advances.map((advance) => ({
                            value: advance.id,
                            label: advance.reason,
                            hint: `Le quedan ${pesosText(advance.left)}`,
                        }))}
                        value={advanceId}
                        onChange={setAdvanceId}
                    />
                    <InputError message={errors['request_id']} />
                    <PortalPaidWithField
                        name="paid_with"
                        value={paidWith}
                        onChange={setPaidWith}
                        error={errors['paid_with']}
                    />
                    {(asked || errors['overrun_reason'] !== undefined) && (
                        <PortalOverrunField
                            field={{
                                id: 'expense-move-overrun',
                                name: 'overrun_reason',
                            }}
                            hint="Este gasto pasa de lo que permite su política. Si no lo dice ahora, se lo pediremos al enviar la comprobación."
                            error={errors['overrun_reason']}
                            later
                        />
                    )}
                    <InputError message={errors['request']} />
                    <div className="grid gap-2">
                        <Button
                            type="submit"
                            loading={processing}
                            className="h-12 w-full"
                        >
                            Pasar al anticipo
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            className="h-12 w-full"
                            onClick={onDone}
                        >
                            Volver
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
