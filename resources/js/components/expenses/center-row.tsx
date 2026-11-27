import { Form } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/expenses/centers';
import type { ExpenseCenterRow } from '@/types';

/** A work center: whether Gastos is on there, and the button that turns it on or off. */
export default function CenterRow({ center }: { center: ExpenseCenterRow }) {
    const tenantSlug = useTenantSlug();

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {center.name}
            </TableCell>
            <TableCell>
                <Badge variant={center.enabled ? 'success' : 'secondary'}>
                    {center.enabled ? 'Activo' : 'Apagado'}
                </Badge>
            </TableCell>
            <TableCell className="text-right">
                <Form
                    {...update.form({
                        tenant: tenantSlug,
                        workCenter: center.id,
                    })}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="enabled"
                                value={center.enabled ? '0' : '1'}
                            />
                            <Button
                                type="submit"
                                variant={center.enabled ? 'ghost' : 'outline'}
                                disabled={processing}
                                aria-label={`${center.enabled ? 'Apagar' : 'Activar'} Gastos en ${center.name}`}
                            >
                                {processing && <Spinner />}
                                {center.enabled ? 'Apagar' : 'Activar'}
                            </Button>
                        </>
                    )}
                </Form>
            </TableCell>
        </TableRow>
    );
}
