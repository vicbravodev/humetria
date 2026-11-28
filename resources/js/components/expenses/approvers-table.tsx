import { Plus, UserCheck } from 'lucide-react';
import { useState } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import ApproverRow from '@/components/expenses/approver-row';
import ApproverSheet from '@/components/expenses/approver-sheet';
import SettingsSection from '@/components/expenses/settings-section';
import { Button } from '@/components/ui/button';
import type { ExpenseApproverRow, Paginated } from '@/types';

/** The people whose expenses someone other than their manager approves first: the exceptions to the org chart. */
export default function ApproversTable({
    approvers,
}: {
    approvers: Paginated<ExpenseApproverRow>;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <div className="flex max-w-[1120px] flex-col gap-4">
            <SettingsSection
                title="Aprobadores por persona"
                description="Por omisión aprueba el jefe directo de cada persona, según el organigrama. Agrega una excepción solo cuando el organigrama no dice quién aprueba sus gastos."
                action={
                    <Button
                        onClick={() => setAdding(true)}
                        className="max-sm:h-11 max-sm:w-full"
                    >
                        <Plus />
                        Nueva excepción
                    </Button>
                }
                empty={
                    approvers.total === 0 ? (
                        <EmptyState
                            icon={UserCheck}
                            title="Todos siguen su organigrama"
                        >
                            Nadie tiene un aprobador distinto a su jefe directo.
                        </EmptyState>
                    ) : undefined
                }
            >
                <ul aria-label="Excepciones" className="divide-y">
                    {approvers.data.map((row) => (
                        <ApproverRow key={row.employeeId} row={row} />
                    ))}
                </ul>
            </SettingsSection>
            <ApproverSheet open={adding} onOpenChange={setAdding} row={null} />
            <Pagination
                page={approvers}
                label="Páginas de aprobadores por persona"
                pinned={false}
            />
        </div>
    );
}
