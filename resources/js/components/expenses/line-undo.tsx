import { useState } from 'react';
import UndoDialog from '@/components/expenses/undo-dialog';
import { Button } from '@/components/ui/button';
import { undoLineText, undoUntilText } from '@/lib/expenses/undo';
import { undo as undoLine } from '@/routes/tenant/expenses/lines';
import type { ExpenseRequestDetail, ReviewExpenseLine } from '@/types';

/**
 * «Deshacer» on a receipt accounting already decided (lienzo AjDeshacer, C-29): it goes back to «Por revisar», with a
 * reason, while its request is not paid nor its advance closed and the term of the company allows it.
 */
export default function LineUndo({
    request,
    target,
    line,
    until,
}: {
    request: ExpenseRequestDetail;
    target: { tenant: string; expenseRequest: string; line: string };
    line: ReviewExpenseLine;
    until: string | null;
}) {
    const [open, setOpen] = useState(false);
    const text = undoLineText(line.category, request.kind, request.status);
    const said = undoUntilText(until);

    return (
        <div className="flex flex-wrap items-center justify-between gap-2">
            {said !== null && (
                <span className="text-meta text-muted-foreground">{said}</span>
            )}
            <UndoDialog
                id={line.id}
                open={open}
                onOpenChange={setOpen}
                title={text.title}
                description={text.description}
                until={null}
                form={undoLine.form(target)}
                trigger={
                    <Button variant="link" className="ml-auto px-0">
                        Deshacer
                    </Button>
                }
            />
        </div>
    );
}
