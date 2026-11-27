import { Form } from '@inertiajs/react';
import { useState } from 'react';
import ApproverSheet from '@/components/expenses/approver-sheet';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/expenses/approvers';
import type { ExpenseApproverRow } from '@/types';

/** A person whose expenses someone else approves first: change who, or send them back to their org chart. */
export default function ApproverRow({ row }: { row: ExpenseApproverRow }) {
    const tenantSlug = useTenantSlug();
    const [editing, setEditing] = useState(false);

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {row.employee}
            </TableCell>
            <TableCell className="whitespace-normal">{row.approver}</TableCell>
            <TableCell className="text-right">
                <div className="flex justify-end gap-1">
                    <Button variant="ghost" onClick={() => setEditing(true)}>
                        Cambiar
                    </Button>
                    <Form
                        {...update.form(tenantSlug)}
                        options={{ preserveScroll: true }}
                    >
                        <input
                            type="hidden"
                            name="employee_id"
                            value={row.employeeId}
                        />
                        <input type="hidden" name="approver_id" value="" />
                        <Button
                            type="submit"
                            variant="ghost"
                            aria-label={`Quitar el aprobador de ${row.employee}`}
                        >
                            Quitar
                        </Button>
                    </Form>
                    <ApproverSheet
                        open={editing}
                        onOpenChange={setEditing}
                        row={row}
                    />
                </div>
            </TableCell>
        </TableRow>
    );
}
