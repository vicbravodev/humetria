import { KeyRound, UserMinus } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import RemoveMemberDialog from '@/components/tenancy/remove-member-dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { edit } from '@/routes/tenant/members/permissions';
import type { MemberRow } from '@/types';

/** Behind the "…" of someone's row: their permissions besides their role, and taking their access away, after confirming. Their role changes in its own cell. */
export default function MemberRowActions({ member }: { member: MemberRow }) {
    const [removing, setRemoving] = useState(false);
    const tenantSlug = useTenantSlug();

    return (
        <>
            <RowMenu
                label={`Acciones de ${member.name}`}
                test="member-actions"
                items={[
                    {
                        label: 'Permisos adicionales',
                        icon: KeyRound,
                        href: edit({ tenant: tenantSlug, member: member.id }),
                    },
                    {
                        label: 'Quitar acceso',
                        icon: UserMinus,
                        onSelect: () => setRemoving(true),
                        destructive: true,
                    },
                ]}
            />
            <RemoveMemberDialog
                member={member}
                open={removing}
                onOpenChange={setRemoving}
            />
        </>
    );
}
