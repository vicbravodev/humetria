import { Pencil } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import RequirementDialog from '@/components/onboarding/requirement-dialog';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import type { DocumentRequirementRow } from '@/types';

/** One document of the catalog: its name, whether it is required and whether it is still asked; editable for whoever configures. */
export default function RequirementRow({
    requirement,
    canManage,
}: {
    requirement: DocumentRequirementRow;
    canManage: boolean;
}) {
    const [editing, setEditing] = useState(false);

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {requirement.name}
            </TableCell>
            <TableCell>
                <Badge variant="outline">
                    {requirement.required ? 'Obligatorio' : 'Opcional'}
                </Badge>
            </TableCell>
            <TableCell>
                <Badge variant={requirement.active ? 'success' : 'secondary'}>
                    {requirement.active ? 'Se pide' : 'Archivado'}
                </Badge>
            </TableCell>
            <TableCell className="text-right">
                {canManage && (
                    <>
                        <RowMenu
                            label={`Acciones de ${requirement.name}`}
                            items={[
                                {
                                    label: 'Editar',
                                    icon: Pencil,
                                    onSelect: () => setEditing(true),
                                },
                            ]}
                        />
                        <RequirementDialog
                            key={`${requirement.id}-${String(editing)}`}
                            requirement={requirement}
                            open={editing}
                            onOpenChange={setEditing}
                        />
                    </>
                )}
            </TableCell>
        </TableRow>
    );
}
