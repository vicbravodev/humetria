import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { pesosText } from '@/lib/expenses/pesos';
import { accept, acceptUpToCap } from '@/routes/tenant/expenses/lines';
import type { ReviewExpenseLine } from '@/types';

/**
 * Accounting accepts a receipt: for its cap when it is over it and the policy allows it («Aceptar $800.00», the rest the
 * person's), or whole («Aceptar todo» beside it, «Aceptar» alone; `whole` names the amount instead). What is open stays open.
 */
export default function ReviewAccept({
    target,
    line,
    whole = false,
}: {
    target: { tenant: string; expenseRequest: string; line: string };
    line: ReviewExpenseLine;
    /** Name the amount of the whole button: «Aceptar $7,968.28». */
    whole?: boolean;
}) {
    const options = { preserveScroll: true, preserveState: true };
    const all = whole
        ? `Aceptar ${pesosText(line.amount)}`
        : line.upToCap === null
          ? 'Aceptar'
          : 'Aceptar todo';

    return (
        <>
            {line.upToCap !== null && (
                <Form {...acceptUpToCap.form(target)} options={options}>
                    <Button variant="outline" className="max-sm:h-11">
                        Aceptar {pesosText(line.upToCap)}
                    </Button>
                </Form>
            )}
            <Form {...accept.form(target)} options={options}>
                <Button className="max-sm:h-11">{all}</Button>
            </Form>
        </>
    );
}
