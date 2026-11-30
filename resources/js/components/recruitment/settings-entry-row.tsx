import { Archive, Pencil } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import RowMenu from '@/components/humetria/row-menu';
import SettingsEntryDialog from '@/components/recruitment/settings-entry-dialog';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { archive } from '@/routes/tenant/recruitment/settings/catalogs';
import type { RecruitmentCatalog, RecruitmentCatalogEntry } from '@/types';

/** One entry of a catalog: its name, whether it is in use and, for whoever configures, rename and archive. */
export default function SettingsEntryRow({
    catalog,
    entry,
    canManage,
}: {
    catalog: { key: RecruitmentCatalog; add: string };
    entry: RecruitmentCatalogEntry;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [renaming, setRenaming] = useState(false);
    const [archiving, setArchiving] = useState(false);

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <span className="font-medium">{entry.name}</span>
                {entry.system && (
                    <span className="block text-sm text-muted-foreground">
                        Humetría la usa para registrar de dónde llega cada
                        postulación: no se cambia ni se archiva.
                    </span>
                )}
            </TableCell>
            <TableCell>
                {entry.system ? (
                    <Badge variant="outline">Fija</Badge>
                ) : (
                    <Badge variant={entry.archived ? 'secondary' : 'success'}>
                        {entry.archived ? 'Archivado' : 'En uso'}
                    </Badge>
                )}
            </TableCell>
            <TableCell className="text-right">
                {canManage && !entry.archived && !entry.system && (
                    <>
                        <RowMenu
                            label={`Acciones de ${entry.name}`}
                            items={[
                                {
                                    label: 'Cambiar nombre',
                                    icon: Pencil,
                                    onSelect: () => setRenaming(true),
                                },
                                {
                                    label: 'Archivar',
                                    icon: Archive,
                                    onSelect: () => setArchiving(true),
                                    destructive: true,
                                },
                            ]}
                        />
                        <SettingsEntryDialog
                            open={renaming}
                            onOpenChange={setRenaming}
                            catalog={catalog}
                            entry={entry}
                        />
                        <ConfirmDialog
                            open={archiving}
                            onOpenChange={setArchiving}
                            title={`¿Archivar ${entry.name}?`}
                            description="Dejará de ofrecerse. Las postulaciones que ya lo usan lo conservan."
                            confirmLabel="Archivar"
                            form={archive.form({
                                tenant: tenantSlug,
                                catalog: catalog.key,
                                entry: entry.id,
                            })}
                            preserveScroll
                        />
                    </>
                )}
            </TableCell>
        </TableRow>
    );
}
