import { router } from '@inertiajs/react';
import { Archive, ArchiveRestore, Pencil } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import ArchiveWorkCenterDialog from '@/components/tenancy/archive-work-center-dialog';
import WorkCenterDialog from '@/components/tenancy/work-center-dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { restore, update } from '@/routes/tenant/work-centers';
import type { MexicanStateOption, WorkCenterRow } from '@/types';

type Action = 'edit' | 'archive';

/**
 * What can be done with a work center, behind one "…" button: an active one is edited or archived (apart, in the
 * destructive color); an archived one is only restored.
 */
export default function WorkCenterRowActions({
    workCenter,
    states,
}: {
    workCenter: WorkCenterRow;
    states: MexicanStateOption[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState<Action | null>(null);
    const dialog = (action: Action) => ({
        open: open === action,
        onOpenChange: (isOpen: boolean) => setOpen(isOpen ? action : null),
    });
    const ids = { tenant: tenantSlug, workCenter: workCenter.id };

    return (
        <>
            <RowMenu
                label={`Acciones de ${workCenter.name}`}
                test="work-center-actions"
                items={
                    workCenter.archived_on === null
                        ? [
                              {
                                  label: 'Editar',
                                  icon: Pencil,
                                  onSelect: () => setOpen('edit'),
                              },
                              {
                                  label: 'Archivar',
                                  icon: Archive,
                                  onSelect: () => setOpen('archive'),
                                  destructive: true,
                              },
                          ]
                        : [
                              {
                                  label: 'Restaurar',
                                  icon: ArchiveRestore,
                                  afterClose: () => router.visit(restore(ids)),
                              },
                          ]
                }
            />
            <WorkCenterDialog
                {...dialog('edit')}
                copy={{
                    title: 'Editar centro de trabajo',
                    description: `Corrige los datos de ${workCenter.name}.`,
                    submit: 'Guardar',
                }}
                form={update.form(ids)}
                states={states}
                workCenter={workCenter}
            />
            <ArchiveWorkCenterDialog
                {...dialog('archive')}
                workCenter={workCenter}
            />
        </>
    );
}
