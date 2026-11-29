import { Link } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Notice from '@/components/humetria/notice';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import CenterRow from '@/components/expenses/center-row';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useNavTenant } from '@/hooks/use-nav-tenant';
import { index as workCenters } from '@/routes/tenant/work-centers';
import type { ExpenseCenterRow, Paginated } from '@/types';

/** The work centers in use and whether their people may ask for expenses. A new center starts with Gastos off. */
export default function CentersTable({
    centers,
}: {
    centers: Paginated<ExpenseCenterRow>;
}) {
    const tenant = useNavTenant();

    if (centers.total === 0) {
        return (
            <EmptyState
                icon={Building2}
                title="Aún no hay centros de trabajo"
                {...(tenant?.can.view_work_centers === true
                    ? {
                          action: (
                              <Button asChild>
                                  <Link href={workCenters.url(tenant.slug)}>
                                      Ir a centros de trabajo
                                  </Link>
                              </Button>
                          ),
                      }
                    : {})}
            >
                Agrega tus centros de trabajo para decidir en cuáles se pueden
                pedir gastos.
            </EmptyState>
        );
    }

    return (
        <section aria-label="Centros activos" className="grid gap-6">
            <Notice>
                Al apagar un centro, su gente ya no puede pedir nada nuevo. Un
                centro con solicitudes abiertas no se apaga hasta que se
                cierren.
            </Notice>
            <StackedTable>
                <TableCaption className="sr-only">Centros activos</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Centro de trabajo</TableHead>
                        <TableHead className="text-right">Personas</TableHead>
                        <TableHead className="pr-6">Gastos</TableHead>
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
