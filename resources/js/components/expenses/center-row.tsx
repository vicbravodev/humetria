import { Form, Link } from '@inertiajs/react';
import InputError from '@/components/humetria/input-error';
import Switch from '@/components/humetria/switch';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { countOf } from '@/lib/plural';
import { update } from '@/routes/tenant/expenses/centers';
import { index } from '@/routes/tenant/expenses/requests';
import type { ExpenseCenterRow } from '@/types';

/**
 * A work center: its people and the switch of Gastos there, which is the submit of its form. On with requests still open
 * it cannot be turned off (criterios C-22): it says how many, with the way to them.
 */
export default function CenterRow({ center }: { center: ExpenseCenterRow }) {
    const tenantSlug = useTenantSlug();
    const locked = center.enabled && center.open > 0;
    const reasonId = `center-${center.id}-open`;

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {center.name}
            </TableCell>
            <TableCell className="text-right text-muted-foreground tabular-nums">
                <span className="md:hidden">Personas: </span>
                {center.people}
            </TableCell>
            <TableCell className="pr-6 whitespace-normal">
                <Form
                    {...update.form({
                        tenant: tenantSlug,
                        workCenter: center.id,
                    })}
                    options={{ preserveScroll: true }}
                    className="flex flex-wrap items-center gap-x-3 gap-y-1"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="enabled"
                                value={center.enabled ? '0' : '1'}
                            />
                            <Switch
                                type="submit"
                                checked={center.enabled}
                                disabled={processing || locked}
                                aria-label={`Gastos en ${center.name}`}
                                aria-describedby={locked ? reasonId : undefined}
                            />
                            <span
                                className={
                                    center.enabled
                                        ? 'font-medium text-primary'
                                        : 'text-muted-foreground'
                                }
                            >
                                {center.enabled ? 'Activo' : 'Apagado'}
                            </span>
                            {locked && (
                                <span
                                    id={reasonId}
                                    className="text-caption text-muted-foreground"
                                >
                                    No se puede apagar:{' '}
                                    {countOf(
                                        center.open,
                                        'solicitud abierta',
                                        'solicitudes abiertas',
                                    )}
                                    .{' '}
                                    <Link
                                        href={index.url(tenantSlug, {
                                            query: {
                                                tab: 'open',
                                                center: center.id,
                                            },
                                        })}
                                        className="font-medium text-primary underline-offset-4 hover:underline"
                                    >
                                        Ver solicitudes
                                    </Link>
                                </span>
                            )}
                            <InputError
                                message={errors['enabled']}
                                className="basis-full"
                            />
                        </>
                    )}
                </Form>
            </TableCell>
        </TableRow>
    );
}
