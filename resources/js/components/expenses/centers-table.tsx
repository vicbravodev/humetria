import { Building2 } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import CenterRow from '@/components/expenses/center-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ExpenseCenterRow, Paginated } from '@/types';

/** The work centers in use and whether their people may ask for expenses. A new center starts with Gastos off. */
export default function CentersTable({
    centers,
}: {
    centers: Paginated<ExpenseCenterRow>;
}) {
    if (centers.total === 0) {
        return (
            <EmptyState icon={Building2} title="Aún no hay centros de trabajo">
                Agrega tus centros de trabajo para decidir en cuáles se pueden
                pedir gastos.
            </EmptyState>
        );
    }

    return (
        <section aria-label="Centros activos" className="grid gap-4">
            <p className="text-sm text-muted-foreground">
                Solo la gente de los centros activos ve Gastos en su portal. Al
                apagar uno, las solicitudes abiertas siguen; ya no se pueden
                pedir nuevas.
            </p>
            <StackedTable>
                <TableCaption className="sr-only">Centros activos</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Centro de trabajo</TableHead>
                        <TableHead>Gastos</TableHead>
                        <TableHead className="w-0">
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {centers.data.map((center) => (
                        <CenterRow key={center.id} center={center} />
                    ))}
                </TableBody>
            </StackedTable>
            <Pagination
                page={centers}
                label="Páginas de centros de trabajo"
                pinned={false}
            />
        </section>
    );
}
