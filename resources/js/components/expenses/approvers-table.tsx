import { Plus, UserCheck } from 'lucide-react';
import { useState } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import ApproverRow from '@/components/expenses/approver-row';
import ApproverSheet from '@/components/expenses/approver-sheet';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ExpenseApproverRow, Paginated } from '@/types';

/** The people whose expenses someone other than their manager approves first: the exceptions to the org chart. */
export default function ApproversTable({
    approvers,
}: {
    approvers: Paginated<ExpenseApproverRow>;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <section aria-label="Aprobadores por persona" className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="max-w-[620px] text-sm text-muted-foreground">
                    Por omisión aprueba el jefe directo de cada persona, según
                    el organigrama. Agrega una excepción solo cuando el
                    organigrama no dice quién aprueba sus gastos.
                </p>
                <Button
                    onClick={() => setAdding(true)}
                    className="max-sm:h-11 max-sm:w-full"
                >
                    <Plus />
                    Nueva excepción
                </Button>
                <ApproverSheet
                    open={adding}
                    onOpenChange={setAdding}
                    row={null}
                />
            </div>
            {approvers.total === 0 ? (
                <EmptyState
                    icon={UserCheck}
                    title="Todos siguen su organigrama"
                >
                    Nadie tiene un aprobador distinto a su jefe directo.
                </EmptyState>
            ) : (
                <>
                    <StackedTable>
                        <TableCaption className="sr-only">
                            Aprobadores por persona
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Persona</TableHead>
                                <TableHead>Aprueba sus gastos</TableHead>
                                <TableHead className="w-0">
                                    <span className="sr-only">Acciones</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {approvers.data.map((row) => (
                                <ApproverRow key={row.employeeId} row={row} />
                            ))}
                        </TableBody>
                    </StackedTable>
                    <Pagination
                        page={approvers}
                        label="Páginas de aprobadores por persona"
                        pinned={false}
                    />
                </>
            )}
        </section>
    );
}
