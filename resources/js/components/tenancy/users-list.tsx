import { Link } from '@inertiajs/react';
import { Users } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import UsersTable from '@/components/tenancy/users-table';
import UsersToolbar from '@/components/tenancy/users-toolbar';
import { Button } from '@/components/ui/button';
import { usersQuery } from '@/lib/platform-users';
import { index } from '@/routes/platform-users';
import type { Paginated, PlatformUserFilters, PlatformUserRow } from '@/types';

/** The people of a view of «Equipo Humetría», searched and paged on the server. */
export default function UsersList({
    users,
    filters,
}: {
    users: Paginated<PlatformUserRow>;
    filters: PlatformUserFilters;
}) {
    return (
        <>
            <UsersToolbar filters={filters} />
            {users.data.length === 0 ? (
                <EmptyState
                    icon={Users}
                    title="Nadie coincide con tu búsqueda"
                    action={
                        <Button asChild variant="outline">
                            <Link
                                href={index.url({
                                    query: usersQuery({ ...filters, q: '' }),
                                })}
                            >
                                Quitar búsqueda
                            </Link>
                        </Button>
                    }
                >
                    Prueba con otro nombre o con una parte del correo.
                </EmptyState>
            ) : (
                <UsersTable users={users.data} />
            )}
            <Pagination
                previous="Ver más recientes"
                next="Ver más antiguos"
                page={users}
                label="Páginas de personas"
            />
        </>
    );
}
