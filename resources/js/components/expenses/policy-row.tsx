import { useState } from 'react';
import PolicySheet from '@/components/expenses/policy-sheet';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosText } from '@/lib/expenses/pesos';
import { destroy } from '@/routes/tenant/expenses/policies';
import type { ExpensePolicyCategory, ExpensePolicyRow } from '@/types';

/** A policy: whom it goes to, its cap per line of each category, its cap without invoice; change it or delete it. */
export default function PolicyRow({
    policy,
    categories,
}: {
    policy: ExpensePolicyRow;
    categories: ExpensePolicyCategory[];
}) {
    const tenantSlug = useTenantSlug();
    const [editing, setEditing] = useState(false);
    const caps = categories.flatMap((category) => {
        const cap = policy.caps[category.id];

        return cap === undefined ? [] : [`${category.name} ${pesosText(cap)}`];
    });

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {policy.name}
            </TableCell>
            <TableCell className="whitespace-normal">{policy.target}</TableCell>
            <TableCell className="whitespace-normal text-muted-foreground">
                <span className="md:hidden">Por partida: </span>
                {caps.length === 0 ? 'Sin topes' : caps.join(' · ')}
            </TableCell>
            <TableCell className="text-muted-foreground">
                <span className="md:hidden">Sin factura: </span>
                {policy.noInvoiceCap === null
                    ? 'Sin tope'
                    : pesosText(policy.noInvoiceCap)}
            </TableCell>
            <TableCell className="text-right">
                <Button variant="ghost" onClick={() => setEditing(true)}>
                    Cambiar
                </Button>
                {policy.deletable && (
                    <ConfirmDialog
                        trigger={<Button variant="ghost">Borrar</Button>}
                        title={`¿Borrar la política «${policy.name}»?`}
                        description={
                            policy.scope === 'default'
                                ? 'Quien no tenga política de su grupo o nivel se queda sin topes desde ahora. Las partidas ya capturadas no cambian.'
                                : 'Su gente sigue la política de toda la empresa desde ahora. Las partidas ya capturadas no cambian.'
                        }
                        confirmLabel="Borrar"
                        form={destroy.form({
                            tenant: tenantSlug,
                            policy: policy.id,
                        })}
                        preserveScroll
                    />
                )}
                <PolicySheet
                    open={editing}
                    onOpenChange={setEditing}
                    policy={policy}
                    categories={categories}
                />
            </TableCell>
        </TableRow>
    );
}
