import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    centerHow,
    centerScreensText,
    centerState,
    centerZonesText,
} from '@/lib/attendance/center-state';
import { overviewQuery } from '@/lib/attendance/overview';
import { center as show, index } from '@/routes/tenant/attendance';
import type { ModedCenter } from '@/types';

/**
 * A center in use (Asistencia › Centros y zonas), the whole row a link to its zones and screens: its people, how it
 * marks, its zones and active screens and whether its people can mark in it; beside it, the way to its week.
 */
export default function CenterRow({
    center,
    requiresQr,
}: {
    center: ModedCenter;
    requiresQr: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const state = centerState(center, requiresQr);
    const how = centerHow(center, requiresQr);

    return (
        <TableRow className="relative hover:bg-muted md:h-16">
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                <Link
                    href={show({ tenant: tenantSlug, workCenter: center.id })}
                    aria-label={`Zonas y pantallas de ${center.name}`}
                    className="flex min-h-11 items-center outline-none before:absolute before:inset-0 before:rounded-md focus-visible:before:outline-2 focus-visible:before:outline-offset-2 focus-visible:before:outline-ring focus-visible:before:outline-solid"
                >
                    {center.name}
                </Link>
            </TableCell>
            <TableCell className="tabular-nums md:text-right">
                <span className="md:hidden">Personas: </span>
                {center.people}
            </TableCell>
            <TableCell className="whitespace-normal md:min-w-40">
                <span className="flex flex-col">
                    <span className="font-medium">{how.label}</span>
                    <span className="text-sm text-muted-foreground">
                        {how.note}
                    </span>
                </span>
            </TableCell>
            <TableCell>
                <span className="md:hidden">Zonas: </span>
                {centerZonesText(center)}
            </TableCell>
            <TableCell>
                <span className="md:hidden">Pantallas: </span>
                {centerScreensText(center, requiresQr)}
            </TableCell>
            <TableCell>
                <Badge variant={state.variant}>{state.label}</Badge>
            </TableCell>
            <TableCell className="max-md:w-full md:text-right">
                <span className="flex items-center gap-1 md:justify-end">
                    <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className="relative"
                    >
                        <Link
                            href={index(tenantSlug, {
                                query: overviewQuery({
                                    q: '',
                                    status: 'all',
                                    week: '',
                                    center: center.id,
                                }),
                            })}
                            aria-label={`Ver la semana de ${center.name}`}
                        >
                            Ver su semana
                        </Link>
                    </Button>
                    <ChevronRight
                        aria-hidden
                        className="size-5 text-muted-foreground max-md:hidden"
                    />
                </span>
            </TableCell>
        </TableRow>
    );
}
