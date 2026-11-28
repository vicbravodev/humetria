import { Form } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useState } from 'react';
import ApproverSheet from '@/components/expenses/approver-sheet';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { remove } from '@/routes/tenant/expenses/approvers';
import type { ExpenseApproverRow } from '@/types';

/** A person whose expenses someone else approves first, «persona → la aprueba»: change who, or send them back to their org chart. */
export default function ApproverRow({ row }: { row: ExpenseApproverRow }) {
    const tenantSlug = useTenantSlug();
    const [editing, setEditing] = useState(false);

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-8 gap-y-2 px-4 py-3.5 sm:px-6">
            <p className="flex min-w-0 flex-[1_1_16rem] flex-wrap items-center gap-x-2.5 gap-y-1">
                <span className="font-medium">{row.employee}</span>
                <ArrowRight
                    aria-hidden
                    className="size-4 shrink-0 text-muted-foreground"
                />
                <span className="sr-only">la aprueba</span>
                <span className="text-muted-foreground">{row.approver}</span>
            </p>
            <div className="flex shrink-0 gap-1">
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => setEditing(true)}
                    aria-label={`Cambiar el aprobador de ${row.employee}`}
                >
                    Cambiar
                </Button>
                <Form
                    {...remove.form(tenantSlug)}
                    options={{ preserveScroll: true }}
                >
                    <input
                        type="hidden"
                        name="employee_id"
                        value={row.employeeId}
                    />
                    <Button
                        type="submit"
                        variant="ghost"
                        size="sm"
                        aria-label={`Quitar el aprobador de ${row.employee}`}
                    >
                        Quitar
                    </Button>
                </Form>
            </div>
            <ApproverSheet open={editing} onOpenChange={setEditing} row={row} />
        </li>
    );
}
