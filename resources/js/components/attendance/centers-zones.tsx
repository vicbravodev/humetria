import CenterRow from '@/components/attendance/center-row';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ModedCenter, Paginated } from '@/types';

/** The centers in use, a page at a time: how each marks, its zones and screens, and whether its people can mark in it. */
export default function CentersZones({
    centers,
    requiresQr,
}: {
    centers: Paginated<ModedCenter>;
    requiresQr: boolean;
}) {
    return (
        <div className="flex scroll-mt-4 flex-col gap-4">
            <StackedTable>
                <TableHeader>
                    <TableRow>
                        <TableHead>Centro</TableHead>
                        <TableHead>Cómo marca</TableHead>
                        <TableHead className="max-xl:hidden">Zonas</TableHead>
                        <TableHead className="max-xl:hidden">
                            Pantallas
                        </TableHead>
                        <TableHead className="max-xl:hidden">Estado</TableHead>
                        <TableHead>
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {centers.data.map((center) => (
                        <CenterRow
                            key={center.id}
                            center={center}
                            requiresQr={requiresQr}
                        />
                    ))}
                </TableBody>
            </StackedTable>
            <Pagination
                page={centers}
                label="Páginas de centros"
                pinned={false}
            />
        </div>
    );
}
