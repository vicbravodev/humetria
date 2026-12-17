import Pagination from '@/components/humetria/pagination';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatEmployerRegistration } from '@/lib/employer-registration';
import type { LegalCenterRow, Paginated } from '@/types';

/** The registration each center goes out with in its report: its own, the company's, or none. */
const origin = (center: LegalCenterRow) => {
    if (center.fromCompany) {
        return <Badge variant="secondary">De la empresa</Badge>;
    }

    return center.registration === null ? (
        <Badge variant="warning">Sin registro</Badge>
    ) : (
        <Badge variant="outline">Propio</Badge>
    );
};

/** «Qué registro usa cada centro»: how each report names its employer; it is changed in the center. */
export default function LegalCentersTable({
    centers,
}: {
    centers: Paginated<LegalCenterRow>;
}) {
    return (
        <section
            aria-labelledby="legal-centers"
            className="flex flex-col gap-1 overflow-hidden card"
        >
            <div className="flex flex-col gap-1 px-6 pt-6 pb-3">
                <h2 id="legal-centers" className="text-card-title">
                    Qué registro usa cada centro
                </h2>
                <p className="text-sm text-muted-foreground">
                    Así sale en el reporte de cada centro. Se cambia en Centros
                    de trabajo.
                </p>
            </div>
            <Table className="text-sm">
                <TableHeader>
                    <TableRow>
                        <TableHead className="pl-6">Centro</TableHead>
                        <TableHead>Registro</TableHead>
                        <TableHead className="pr-6">De dónde</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {centers.data.map((center) => (
                        <TableRow key={center.id}>
                            <TableCell className="pl-6 font-medium">
                                {center.name}
                            </TableCell>
                            <TableCell className="font-mono">
                                {formatEmployerRegistration(
                                    center.registration,
                                )}
                            </TableCell>
                            <TableCell className="pr-6">
                                {origin(center)}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
            {centers.last_page > 1 && (
                <div className="px-6 pb-4">
                    <Pagination
                        page={centers}
                        label="Páginas de centros"
                        pinned={false}
                    />
                </div>
            )}
        </section>
    );
}
