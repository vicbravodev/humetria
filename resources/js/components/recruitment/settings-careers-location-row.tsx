import { router } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import RowMenu from '@/components/humetria/row-menu';
import SettingsCareersLocationSheet from '@/components/recruitment/settings-careers-location-sheet';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { destroy } from '@/routes/tenant/recruitment/settings/careers/locations';
import type { CareersLocationRow } from '@/types';

/** A center the careers page shows: its name, its public address, whether it has a photo, and edit or stop showing it. */
export default function SettingsCareersLocationRow({
    location,
    canManage,
}: {
    location: CareersLocationRow;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [editing, setEditing] = useState(false);
    const [removing, setRemoving] = useState(false);

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {location.center.label}
            </TableCell>
            <TableCell className="whitespace-normal">
                {location.publicAddress}
            </TableCell>
            <TableCell>
                <Badge
                    variant={
                        location.photoUrl === null ? 'outline' : 'secondary'
                    }
                >
                    {location.photoUrl === null ? 'Sin foto' : 'Con foto'}
                </Badge>
            </TableCell>
            <TableCell className="text-right">
                {canManage && (
                    <>
                        <RowMenu
                            label={`Acciones de ${location.center.label}`}
                            items={[
                                {
                                    label: 'Editar',
                                    icon: Pencil,
                                    onSelect: () => setEditing(true),
                                },
                                {
                                    label: 'Dejar de mostrar',
                                    icon: Trash2,
                                    onSelect: () => setRemoving(true),
                                    destructive: true,
                                },
                            ]}
                        />
                        <SettingsCareersLocationSheet
                            open={editing}
                            onOpenChange={setEditing}
                            location={location}
                        />
                        <ConfirmDialog
                            open={removing}
                            onOpenChange={setRemoving}
                            title={`¿Dejar de mostrar ${location.center.label}?`}
                            description="Se borran su dirección pública y su foto de la página de empleos. El centro sigue igual en tu empresa."
                            confirmLabel="Dejar de mostrar"
                            onConfirm={() =>
                                router.delete(
                                    destroy.url({
                                        tenant: tenantSlug,
                                        location: location.id,
                                    }),
                                    {
                                        preserveScroll: true,
                                        onFinish: () => setRemoving(false),
                                    },
                                )
                            }
                        />
                    </>
                )}
            </TableCell>
        </TableRow>
    );
}
