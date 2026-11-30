import { CircleX } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import Initials from '@/components/humetria/initials';
import RowMenu from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
import { destroy } from '@/routes/tenant/recruitment/settings/hiring-managers';
import type { HiringManagerRow } from '@/types';

/** One person marked as hiring manager: who and where, their open vacancies and requisitions, since when, and «Quitar la marca». */
export default function SettingsHiringRow({
    manager,
    canManage,
}: {
    manager: HiringManagerRow;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [removing, setRemoving] = useState(false);

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <span className="flex items-center gap-2.5">
                    <Initials name={manager.name} />
                    <span className="flex min-w-0 flex-col">
                        <span className="font-medium">{manager.name}</span>
                        <span className="text-sm text-muted-foreground">
                            {manager.where}
                        </span>
                    </span>
                    {!manager.active && (
                        <Badge variant="secondary">Ya no trabaja aquí</Badge>
                    )}
                </span>
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {manager.vacancies}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {manager.requisitions}
            </TableCell>
            <TableCell className="text-muted-foreground tabular-nums">
                {shortDate(manager.since)}
            </TableCell>
            <TableCell className="text-right">
                {canManage && (
                    <>
                        <RowMenu
                            label={`Acciones de ${manager.name}`}
                            items={[
                                {
                                    label: 'Quitar la marca',
                                    icon: CircleX,
                                    onSelect: () => setRemoving(true),
                                    destructive: true,
                                },
                            ]}
                        />
                        <ConfirmDialog
                            open={removing}
                            onOpenChange={setRemoving}
                            title={`¿Quitarle la marca a ${manager.name}?`}
                            description="Deja de ver «Contratación» en su portal y sale del equipo de las vacantes que no están cerradas. Sus evaluaciones enviadas se conservan."
                            confirmLabel="Quitar la marca"
                            form={destroy.form({
                                tenant: tenantSlug,
                                employee: manager.employeeId,
                            })}
                            preserveScroll
                        />
                    </>
                )}
            </TableCell>
        </TableRow>
    );
}
