import { MapPin } from 'lucide-react';
import { useState } from 'react';
import MarkMap from '@/components/attendance/mark-map';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useMarkLocation } from '@/hooks/use-mark-location';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { markName } from '@/lib/attendance/next-step';
import { location } from '@/routes/tenant/attendance/marks';
import type { PersonMark } from '@/types';

/**
 * «Ver en el mapa» of one mark, only for whoever manages the registro: a deliberate click that asks the server for the
 * point (never ahead, never kept in the page) and writes the look to the audit trail.
 */
export default function MarkMapDialog({ mark }: { mark: PersonMark }) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const point = useMarkLocation(
        open ? location.url({ tenant: tenantSlug, mark: mark.id }) : null,
    );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="link" className="h-auto px-0">
                    <MapPin aria-hidden />
                    Ver en el mapa
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{`${markName(mark.type)} de las ${mark.time}`}</DialogTitle>
                    <DialogDescription>
                        Ver dónde marcó queda en la bitácora a tu nombre. El
                        reporte para la autoridad nunca lleva el punto.
                    </DialogDescription>
                </DialogHeader>
                {point === undefined && (
                    <p className="text-sm text-muted-foreground">
                        Cargando el mapa…
                    </p>
                )}
                {point === null && (
                    <Notice tone="warning">
                        No se pudo cargar el punto de esta marca. Intenta de
                        nuevo.
                    </Notice>
                )}
                {point !== undefined && point !== null && (
                    <MarkMap point={point} />
                )}
            </DialogContent>
        </Dialog>
    );
}
