import { Inbox } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import PendingTableRow from '@/components/tenancy/pending-table-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { Paginated, PendingRow } from '@/types';

/**
 * What waits for the person, a page at a time: the tool, what it waits for, whose, since when, and the way to where it is
 * resolved. Empty, it says that what arrives shows here.
 */
export default function PendingTable({
    items,
}: {
    items: Paginated<PendingRow>;
}) {
    if (items.data.length === 0) {
        return (
            <EmptyState icon={Inbox} title="No tienes pendientes.">
                Lo nuevo aparece aquí en cuanto llegue.
            </EmptyState>
        );
    }

    return (
        <>
            <StackedTable>
                <TableCaption className="sr-only">Pendientes</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead className="max-xl:hidden">
                            Herramienta
                        </TableHead>
                        <TableHead>Qué espera</TableHead>
                        <TableHead>De quién</TableHead>
                        <TableHead>Desde</TableHead>
                        <TableHead className="pr-6 text-right">
                            <span className="sr-only">Acción</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {/* Rows of one source can share where and what (offline marks, requests): the page's own order tells them apart. */}
                    {items.data.map((row, index) => (
                        <PendingTableRow
                            key={`${items.current_page}-${index}`}
                            row={row}
                        />
                    ))}
                </TableBody>
            </StackedTable>
            <Pagination page={items} label="Páginas de pendientes" />
        </>
    );
}
