import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import CategorySheet from '@/components/expenses/category-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { archive } from '@/routes/tenant/expenses/categories';
import type { ExpenseCategoryRow } from '@/types';

/** A category: its name, its SAT keys and, while in use, change and archive. */
export default function CategoryRow({
    category,
}: {
    category: ExpenseCategoryRow;
}) {
    const tenantSlug = useTenantSlug();
    const [editing, setEditing] = useState(false);

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {category.name}
            </TableCell>
            <TableCell className="whitespace-normal text-muted-foreground">
                {category.satPrefixes.length === 0
                    ? 'Sin claves'
                    : category.satPrefixes.join(', ')}
            </TableCell>
            <TableCell>
                <Badge variant={category.archived ? 'secondary' : 'success'}>
                    {category.archived ? 'Archivada' : 'En uso'}
                </Badge>
            </TableCell>
            <TableCell className="text-right">
                {!category.archived && (
                    <div className="flex justify-end gap-1">
                        <Button
                            variant="ghost"
                            onClick={() => setEditing(true)}
                        >
                            Cambiar
                        </Button>
                        <ConfirmDialog
                            trigger={<Button variant="ghost">Archivar</Button>}
                            title={`¿Archivar ${category.name}?`}
                            description="Dejará de ofrecerse. Las partidas que ya la usan la conservan."
                            confirmLabel="Archivar"
                            form={archive.form({
                                tenant: tenantSlug,
                                category: category.id,
                            })}
                            preserveScroll
                        />
                        <CategorySheet
                            open={editing}
                            onOpenChange={setEditing}
                            category={category}
                        />
                    </div>
                )}
            </TableCell>
        </TableRow>
    );
}
