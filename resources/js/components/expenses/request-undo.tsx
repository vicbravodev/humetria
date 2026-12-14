import { useState } from 'react';
import UndoDialog from '@/components/expenses/undo-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { undoRequestText, undoUntilText } from '@/lib/expenses/undo';
import {
    undoPaid,
    undoReject,
    undoRelease,
    undoReturned,
} from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail, ExpenseRequestUndo } from '@/types';

const ROUTES = {
    payment: undoPaid,
    return: undoReturned,
    release: undoRelease,
    rejection: undoReject,
} satisfies Record<ExpenseRequestUndo['kind'], typeof undoPaid>;

/**
 * Accounting undoes its decision on the request as a whole (C-29): a payment, a confirmed return, the release of an advance
 * or its rejection. The request goes back a step; the person is not told.
 */
export default function RequestUndo({
    request,
    undo,
}: {
    request: ExpenseRequestDetail;
    undo: ExpenseRequestUndo;
}) {
    const tenant = useTenantSlug();
    const [open, setOpen] = useState(false);
    const text = undoRequestText(undo.kind);

    return (
        <UndoDialog
            id={request.id}
            open={open}
            onOpenChange={setOpen}
            title={text.title}
            description={text.description}
            until={undoUntilText(undo.until)}
            form={ROUTES[undo.kind].form({
                tenant,
                expenseRequest: request.id,
            })}
            trigger={
                <Button variant="outline" className="max-sm:h-11 max-sm:w-full">
                    {text.button}
                </Button>
            }
        />
    );
}
