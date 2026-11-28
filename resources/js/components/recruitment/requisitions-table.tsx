import StackedTable from '@/components/humetria/stacked-table';
import RequisitionRow from '@/components/recruitment/requisition-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { RequisitionRow as Row, RequisitionTab } from '@/types';

/** The page of requisitions as a table with a muted header; on a phone each row becomes a card. */
export default function RequisitionsTable({
    tab,
    requisitions,
    remindAfterDays,
    canDecide,
    canManage,
}: {
    tab: RequisitionTab;
    requisitions: Row[];
    remindAfterDays: number;
    canDecide: boolean;
    canManage: boolean;
}) {
    return (
        <div className="overflow-x-auto rounded-[14px] border bg-card">
            <StackedTable>
                <TableCaption className="sr-only">Requisiciones</TableCaption>
                <TableHeader className="bg-muted">
                    <TableRow>
                        <TableHead>Puesto</TableHead>
                        <TableHead>La pidió</TableHead>
                        <TableHead>Motivo</TableHead>
                        <TableHead>Rango</TableHead>
                        <TableHead>
                            {tab === 'pending' ? 'Espera' : 'Pedida'}
                        </TableHead>
                        <TableHead>
                            <span className="sr-only">Decisión</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {requisitions.map((requisition) => (
                        <RequisitionRow
                            key={requisition.id}
                            requisition={requisition}
                            remindAfterDays={remindAfterDays}
                            canDecide={canDecide}
                            canManage={canManage}
                        />
                    ))}
                </TableBody>
            </StackedTable>
        </div>
    );
}
