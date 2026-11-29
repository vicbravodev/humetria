import { Link } from '@inertiajs/react';
import { Mail, SearchX, UserPlus } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index } from '@/routes/tenant/members';
import { create } from '@/routes/tenant/members/invitations';
import type { MembersFilters } from '@/types';

/**
 * A tab of «Usuarios» with nobody in it: a search that found nobody, or no invitation open. «Con acceso» is never
 * empty without a search: the owner is always there.
 */
export default function MembersEmpty({ filters }: { filters: MembersFilters }) {
    const tenantSlug = useTenantSlug();

    if (filters.q !== '') {
        return (
            <EmptyState
                icon={SearchX}
                title={`Nadie coincide con «${filters.q}»`}
                action={
                    <Button asChild variant="outline">
                        <Link
                            href={index.url(tenantSlug, {
                                query:
                                    filters.view === 'members'
                                        ? {}
                                        : { view: filters.view },
                            })}
                        >
                            Quitar la búsqueda
                        </Link>
                    </Button>
                }
            >
                Revisa cómo se escribe o busca por el correo.
            </EmptyState>
        );
    }

    return (
        <EmptyState
            icon={Mail}
            title="No hay invitaciones abiertas"
            action={
                <Button asChild>
                    <Link href={create(tenantSlug)}>
                        <UserPlus aria-hidden />
                        Invitar
                    </Link>
                </Button>
            }
        >
            Cuando invites a alguien, su invitación aparecerá aquí hasta que la
            acepte.
        </EmptyState>
    );
}
