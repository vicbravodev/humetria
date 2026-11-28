import { Link } from '@inertiajs/react';
import { SearchX } from 'lucide-react';
import DashboardLineRow from '@/components/expenses/dashboard-line-row';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/expenses';
import type { ExpenseDashboardLine, Paginated } from '@/types';

/** What was spent in the period, line by line, the latest first, a page at a time; with nothing, a way back to everything. */
export default function DashboardLines({
    lines,
}: {
    lines: Paginated<ExpenseDashboardLine>;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <section
            aria-labelledby="expenses-lines"
            className="flex flex-col gap-3"
        >
            <h2 id="expenses-lines" className="text-lg leading-7 font-semibold">
                Gastos del periodo
            </h2>
            {lines.total === 0 ? (
                <EmptyState
                    icon={SearchX}
                    title="No hay gastos con estos filtros"
                    action={
                        <Button asChild variant="outline">
                            <Link href={index.url(tenantSlug)}>
                                Ver el mes completo
                            </Link>
                        </Button>
                    }
                >
                    Prueba con otro periodo o quita algún filtro.
                </EmptyState>
            ) : (
                <>
                    <StackedTable>
                        <TableCaption className="sr-only">
                            Gastos del periodo
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Fecha</TableHead>
                                <TableHead>Persona</TableHead>
                                <TableHead>Categoría</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="pr-6 text-right">
                                    Monto (MXN)
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {lines.data.map((line) => (
                                <DashboardLineRow key={line.id} line={line} />
                            ))}
                        </TableBody>
                    </StackedTable>
                    <Pagination page={lines} label="Páginas de gastos" />
                </>
            )}
        </section>
    );
}
