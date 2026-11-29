import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import ProjectSheet from '@/components/expenses/project-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { archive } from '@/routes/tenant/expenses/projects';
import type { ExpenseProjectRow } from '@/types';

/** A project or client: its name and, while in use, rename and archive. */
export default function ProjectRow({
    project,
}: {
    project: ExpenseProjectRow;
}) {
    const tenantSlug = useTenantSlug();
    const [editing, setEditing] = useState(false);

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {project.name}
            </TableCell>
            <TableCell>
                <Badge variant={project.archived ? 'secondary' : 'success'}>
                    {project.archived ? 'Archivado' : 'En uso'}
                </Badge>
            </TableCell>
            <TableCell className="text-right">
                {!project.archived && (
                    <div className="flex justify-end gap-1">
                        <Button
                            variant="ghost"
                            onClick={() => setEditing(true)}
                        >
                            Cambiar
                        </Button>
                        <ConfirmDialog
                            trigger={<Button variant="ghost">Archivar</Button>}
                            title={`¿Archivar ${project.name}?`}
                            description="Dejará de ofrecerse. Las solicitudes que ya lo nombran lo conservan."
                            confirmLabel="Archivar"
                            form={archive.form({
                                tenant: tenantSlug,
                                project: project.id,
                            })}
                            preserveScroll
                        />
                        <ProjectSheet
                            open={editing}
                            onOpenChange={setEditing}
                            project={project}
                        />
                    </div>
                )}
            </TableCell>
        </TableRow>
    );
}
