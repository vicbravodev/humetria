import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    centerHow,
    centerPeopleText,
    centerScreensText,
    centerState,
    centerZonesText,
} from '@/lib/attendance/center-state';
import { overviewQuery } from '@/lib/attendance/overview';
import { center as show, index } from '@/routes/tenant/attendance';
import type { ModedCenter } from '@/types';

/** Shown only from 768 to 1280 px, where the zones, screens and state fold into the other cells to fit the row. */
const FOLDED = 'hidden md:max-xl:block';

/**
 * A center in use (Asistencia › Centros y zonas), the whole row a link to its zones and screens: its people, how it
 * marks, its zones and active screens and whether its people can mark in it; beside it, the way to its week. Up to
 * 1280 px the zones and screens go under «Cómo marca» and the state under the name; on a phone the row is a card.
 */
export default function CenterRow({ center }: { center: ModedCenter }) {
    const tenantSlug = useTenantSlug();
    // Whether its rules ask for the QR: its own over the company's (criterio 4.1).
    const asks = center.requiresQr;
    const state = centerState(center, asks);
    const how = centerHow(center, asks);
    const badge = <Badge variant={state.variant}>{state.label}</Badge>;

    return (
        <TableRow className="relative hover:bg-muted md:h-16">
            <TableCell className="whitespace-normal max-md:w-full">
                <span className="flex flex-col items-start gap-0.5">
                    <Link
                        href={show({
                            tenant: tenantSlug,
                            workCenter: center.id,
                        })}
                        aria-label={`Zonas y pantallas de ${center.name}`}
                        className="flex min-h-11 items-center font-medium outline-none before:absolute before:inset-0 before:rounded-md focus-visible:before:outline-2 focus-visible:before:outline-offset-2 focus-visible:before:outline-ring focus-visible:before:outline-solid"
                    >
                        {center.name}
                    </Link>
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {centerPeopleText(center.people)}
                    </span>
                    <span className={`${FOLDED} pt-1`}>{badge}</span>
                </span>
            </TableCell>
            <TableCell className="whitespace-normal md:min-w-40">
                <span className="flex flex-col">
                    <span className="font-medium">{how.label}</span>
                    <span className="text-sm text-muted-foreground">
                        {how.note}
                    </span>
                    <span className={`${FOLDED} text-sm`}>
                        {`Zonas: ${centerZonesText(center)} · Pantallas: ${centerScreensText(center, asks)}`}
                    </span>
                </span>
            </TableCell>
            <TableCell className="md:max-xl:hidden">
                <span className="md:hidden">Zonas: </span>
                {centerZonesText(center)}
            </TableCell>
            <TableCell className="md:max-xl:hidden">
                <span className="md:hidden">Pantallas: </span>
                {centerScreensText(center, asks)}
            </TableCell>
            <TableCell className="md:max-xl:hidden">{badge}</TableCell>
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
