import { Link } from '@inertiajs/react';
import { FileCheck } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { markName } from '@/lib/attendance/next-step';
import { requestWords } from '@/lib/attendance/person-words';
import { dayTitle } from '@/lib/attendance/week-text';
import { index } from '@/routes/tenant/attendance/corrections';
import type { AttendancePersonProps } from '@/types';

const STATUS: Record<
    string,
    { label: string; variant: 'warning' | 'success' | 'secondary' }
> = {
    pending: { label: 'Pendiente', variant: 'warning' },
    approved: { label: 'Aprobada', variant: 'success' },
    rejected: { label: 'Rechazada', variant: 'secondary' },
};

/**
 * «Correcciones» of a person (board Persona): what they asked to change in their record, the newest first, ten at a time,
 * each with what they said and, once resolved, RH's note (both only for whoever manages the registro, M4). A request that
 * waits opens in the queue of Correcciones.
 */
export default function PersonCorrections({
    corrections,
    person,
}: Pick<AttendancePersonProps, 'corrections' | 'person'>) {
    const tenantSlug = useTenantSlug();

    if (corrections.total === 0) {
        return (
            <EmptyState
                icon={FileCheck}
                title="Sin solicitudes de corrección"
                action={
                    <Button asChild variant="outline">
                        <Link href={index(tenantSlug)}>Ir a Correcciones</Link>
                    </Button>
                }
            >
                {`Cuando ${person.name.split(' ')[0]} pida corregir su registro desde su portal, su solicitud aparece aquí y en Correcciones.`}
            </EmptyState>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <ul className="divide-y overflow-hidden card">
                {corrections.data.map((request) => {
                    const status = STATUS[request.status] ?? STATUS['pending'];
                    const words = requestWords(request);

                    return (
                        <li
                            key={request.id}
                            className="flex flex-col gap-2 px-4 py-4 sm:flex-row sm:items-start sm:justify-between sm:gap-x-6 md:px-5"
                        >
                            <div className="flex min-w-0 flex-1 flex-col gap-1">
                                <span className="font-medium">
                                    {`${markName(request.type)} del ${dayTitle(request.date).toLowerCase()} a las ${request.time}`}
                                </span>
                                {words.said !== null && (
                                    <span className="text-sm text-muted-foreground">
                                        {words.said}
                                    </span>
                                )}
                                {words.answered !== null && (
                                    <span className="text-sm">
                                        {words.answered}
                                    </span>
                                )}
                            </div>
                            {/* On a phone the state and its date go above the request, in a row, and the text takes the whole width. */}
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 max-sm:order-first sm:flex-col sm:items-end sm:gap-2">
                                {status !== undefined && (
                                    <Badge variant={status.variant}>
                                        {status.label}
                                    </Badge>
                                )}
                                <span className="text-caption text-muted-foreground">
                                    {`Pedida el ${dayTitle(request.askedAt).toLowerCase()}`}
                                </span>
                                {request.status === 'pending' && (
                                    <Link
                                        href={index(tenantSlug, {
                                            query: { request: request.id },
                                        })}
                                        className="text-sm font-medium text-primary underline-offset-4 hover:underline"
                                    >
                                        Resolver en Correcciones
                                    </Link>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>
            <Pagination
                page={corrections}
                label="Páginas de solicitudes"
                pinned={false}
                preserveState
            />
        </div>
    );
}
