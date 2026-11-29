import { Link } from '@inertiajs/react';
import { UserMinus, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { useIsUnion } from '@/hooks/use-is-union';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/employees';

/** Before any employee, with nobody deactivated yet, or when the search and filters leave none. */
export default function EmployeesEmpty({
    filtered,
    inactive,
    create,
}: {
    filtered: boolean;
    inactive: boolean;
    /** The way to add the first person, for whoever may. */
    create: ReactNode;
}) {
    const union = useIsUnion();
    const tenantSlug = useTenantSlug();

    if (filtered) {
        return (
            <EmptyState
                icon={Users}
                title="Ningún empleado coincide"
                action={
                    <Button asChild variant="outline">
                        <Link
                            href={index.url(tenantSlug, {
                                query: inactive ? { status: 'inactive' } : {},
                            })}
                        >
                            Quitar filtros
                        </Link>
                    </Button>
                }
            >
                Cambia la búsqueda o los filtros para ver a más personas.
            </EmptyState>
        );
    }

    return inactive ? (
        <EmptyState
            icon={UserMinus}
            title="Nadie dado de baja"
            action={
                <Button asChild variant="outline">
                    <Link href={index.url(tenantSlug)}>Ver activos</Link>
                </Button>
            }
        >
            Quien des de baja aparece aquí con su historia, y puedes reactivarle
            cuando quieras.
        </EmptyState>
    ) : union ? (
        <EmptyState
            icon={Users}
            title="Aún no hay personas en el padrón"
            action={create}
        >
            Carga el padrón que te entregó la empresa en un CSV, o da de alta a
            las personas una por una: basta con su ID de la empresa.
        </EmptyState>
    ) : (
        <EmptyState icon={Users} title="Aún no hay empleados" action={create}>
            Da de alta a tu gente una por una o carga un CSV con todos: cada
            quien recibirá sus encuestas por correo o celular.
        </EmptyState>
    );
}
