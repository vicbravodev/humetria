import { Link } from '@inertiajs/react';
import { UserRoundCheck } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { visitorsCaption } from '@/lib/attendance/person-centers';
import { show } from '@/routes/tenant/attendance/people';
import type { AttendanceCenterProps } from '@/types';

/**
 * «Hoy de visita» of a center (criterio 4.2): who may also mark here from other centers, and who did today, since when at
 * this center's hour, with their own center, where their week is counted. Only where someone may visit or did.
 */
export default function CenterVisitors({
    visitors,
}: Pick<AttendanceCenterProps, 'visitors'>) {
    const tenantSlug = useTenantSlug();
    const { enabled, today } = visitors;

    if (enabled === 0 && today.total === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="de-visita"
            className="flex min-w-0 flex-col gap-4 card p-6"
        >
            <div>
                <h2 id="de-visita" className="text-card-title">
                    Hoy de visita
                </h2>
                <p className="text-sm text-muted-foreground">
                    {visitorsCaption(enabled)}
                </p>
            </div>
            {today.total === 0 ? (
                <EmptyState icon={UserRoundCheck} title="Nadie de visita hoy">
                    Quien marque aquí desde otro centro aparece en esta lista.
                </EmptyState>
            ) : (
                <>
                    <StackedTable>
                        <TableHeader className="bg-muted">
                            <TableRow>
                                <TableHead>Persona</TableHead>
                                <TableHead>Su centro</TableHead>
                                <TableHead>Marcó aquí desde</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {today.data.map((visitor) => (
                                <TableRow key={visitor.id}>
                                    <TableCell className="font-medium max-md:w-full">
                                        <Link
                                            href={show({
                                                tenant: tenantSlug,
                                                employee: visitor.id,
                                            })}
                                            className="inline-flex min-h-11 items-center underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring md:min-h-0"
                                        >
                                            {visitor.name}
                                        </Link>
                                    </TableCell>
                                    <TableCell>{visitor.center}</TableCell>
                                    <TableCell className="tabular-nums">
                                        {visitor.since}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </StackedTable>
                    <Pagination
                        page={today}
                        label="Páginas de visitas de hoy"
                        pinned={false}
                    />
                </>
            )}
        </section>
    );
}
